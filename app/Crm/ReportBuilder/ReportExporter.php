<?php

namespace App\Crm\ReportBuilder;

use App\Models\CustomReport;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;
use XMLWriter;
use ZipArchive;

class ReportExporter
{
    private const SHEET_NAMESPACE = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';

    public function download(CustomReport $report, array $result, string $format): Response
    {
        $format = $format === 'excel' ? 'xlsx' : $format;
        abort_unless(in_array($format, ['csv', 'xlsx'], true), 422, 'قالب خروجی معتبر نیست.');
        abort_if($result['truncated'] ?? false, 422, 'برای دریافت خروجی کامل، بازه یا فیلترهای گزارش را محدود کنید.');

        $filename = 'report-'.($report->getKey() ?? 'export').'.'.$format;
        $headers = ['Cache-Control' => 'private, no-store'];

        if ($format === 'csv') {
            return response()->streamDownload(function () use ($result) {
                $output = fopen('php://output', 'wb');
                try {
                    fwrite($output, "\xEF\xBB\xBF");
                    foreach ($this->rows($result, false) as $row) {
                        fputcsv($output, $row, ',', '"', '', "\r\n");
                    }
                } finally {
                    fclose($output);
                }
            }, $filename, $headers + ['Content-Type' => 'text/csv; charset=UTF-8']);
        }

        abort_unless(class_exists(ZipArchive::class) && class_exists(XMLWriter::class), 503, 'خروجی Excel در این محیط در دسترس نیست.');

        $path = tempnam(sys_get_temp_dir(), 'crm-report-');
        if ($path === false) {
            throw new RuntimeException('Unable to allocate the report download.');
        }

        try {
            $this->writeWorkbook($path, $this->rows($result, true));

            return response()->download($path, $filename, $headers + [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ])->deleteFileAfterSend(true);
        } catch (\Throwable $error) {
            unlink($path);
            throw $error;
        }
    }

    private function rows(array $result, bool $workbook): iterable
    {
        $columns = $result['columns'];
        $labels = array_map(static fn (array $column): string => $column['label'] ?? $column['field'], $columns);
        yield $workbook ? $labels : array_map($this->csvValue(...), $labels);

        foreach ($result['data'] as $row) {
            $values = (array) $row;
            yield array_map(function (array $column) use ($values, $workbook) {
                $value = $values[$column['field']] ?? null;
                if (is_string($value) && ($column['type'] ?? null) === 'number' && $this->isDecimal($value)) {
                    if ($workbook && strlen(ltrim(str_replace('.', '', ltrim($value, '-')), '0')) <= 15) {
                        return $value + 0;
                    }

                    return $value;
                }

                return $workbook ? $value : $this->csvValue($value);
            }, $columns);
        }
    }

    private function isDecimal(string $value): bool
    {
        return preg_match('/^-?[0-9]+(?:\.[0-9]+)?\z/', $value) === 1;
    }

    private function csvValue(mixed $value): mixed
    {
        if (is_string($value) && preg_match('/^(?:[\t\r\n]|[\p{Z}\p{C}\s]*[=+@\-])/u', $value)) {
            return "'".$value;
        }

        return $value;
    }

    private function writeWorkbook(string $path, iterable $rows): void
    {
        $archive = new ZipArchive;
        if ($archive->open($path, ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Unable to open the report workbook.');
        }

        try {
            foreach ($this->workbookParts() as $name => $contents) {
                if (! $archive->addFromString($name, $contents)) {
                    throw new RuntimeException('Unable to write the report workbook.');
                }
            }

            if (! $archive->addFromString('xl/worksheets/sheet1.xml', $this->worksheet($rows))) {
                throw new RuntimeException('Unable to write the report worksheet.');
            }
        } finally {
            if (! $archive->close()) {
                throw new RuntimeException('Unable to finalize the report workbook.');
            }
        }

        clearstatcache(true, $path);
    }

    private function workbookParts(): array
    {
        return [
            '[Content_Types].xml' => <<<'XML'
                <Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">
                    <Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>
                    <Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>
                    <Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>
                </Types>
                XML,
            '_rels/.rels' => <<<'XML'
                <Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">
                    <Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>
                </Relationships>
                XML,
            'xl/workbook.xml' => <<<'XML'
                <workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">
                    <bookViews><workbookView/></bookViews>
                    <sheets><sheet name="گزارش" sheetId="1" r:id="rId1"/></sheets>
                </workbook>
                XML,
            'xl/_rels/workbook.xml.rels' => <<<'XML'
                <Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">
                    <Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>
                </Relationships>
                XML,
        ];
    }

    private function worksheet(iterable $rows): string
    {
        $xml = new XMLWriter;
        $xml->openMemory();
        $xml->startDocument('1.0', 'UTF-8');
        $xml->startElementNs(null, 'worksheet', self::SHEET_NAMESPACE);
        $xml->startElement('sheetViews');
        $xml->startElement('sheetView');
        $xml->writeAttribute('workbookViewId', '0');
        $xml->writeAttribute('rightToLeft', '1');
        $xml->endElement();
        $xml->endElement();
        $xml->startElement('sheetData');

        foreach ($rows as $row) {
            $xml->startElement('row');
            foreach ($row as $value) {
                $this->writeCell($xml, $value);
            }
            $xml->endElement();
        }

        $xml->endDocument();

        return $xml->outputMemory();
    }

    private function writeCell(XMLWriter $xml, mixed $value): void
    {
        $xml->startElement('c');

        if (is_int($value) || (is_float($value) && is_finite($value))) {
            $xml->writeElement('v', json_encode($value, JSON_THROW_ON_ERROR));
        } elseif (is_bool($value)) {
            $xml->writeAttribute('t', 'b');
            $xml->writeElement('v', $value ? '1' : '0');
        } elseif ($value !== null) {
            $xml->writeAttribute('t', 'inlineStr');
            $xml->startElement('is');
            $xml->startElement('t');
            $xml->writeAttribute('xml:space', 'preserve');
            $text = preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', (string) $value);
            $xml->text($text ?? '');
            $xml->endElement();
            $xml->endElement();
        }

        $xml->endElement();
    }
}
