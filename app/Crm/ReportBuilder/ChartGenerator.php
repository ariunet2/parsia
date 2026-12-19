<?php

namespace App\Crm\ReportBuilder;

use Illuminate\Support\Collection;

class ChartGenerator
{
    public function generate(Collection $data, array $config): array
    {
        $type = $config['type'] ?? 'bar';
        $xAxis = $config['x_axis'] ?? null;
        $yAxis = $config['y_axis'] ?? null;

        if (!$xAxis || !$yAxis) {
            throw new \InvalidArgumentException('محورهای X و Y باید مشخص شوند');
        }

        $chartData = $this->prepareData($data, $xAxis, $yAxis);
        if (isset($config['series_label']) && is_string($yAxis)) {
            $chartData['series'][0]['name'] = $config['series_label'];
        }

        return [
            'type' => $type,
            'data' => $chartData,
            'options' => $this->getChartOptions($type, $config),
        ];
    }

    private function prepareData(Collection $data, string $xAxis, string|array $yAxis): array
    {
        $labels = $data->pluck($xAxis)->toArray();
        
        if (is_array($yAxis)) {
            // Multiple series
            $series = [];
            foreach ($yAxis as $axis) {
                $series[] = [
                    'name' => $axis['label'] ?? $axis['field'],
                    'data' => $data->pluck($axis['field'])->toArray(),
                ];
            }
            
            return [
                'labels' => $labels,
                'series' => $series,
            ];
        }

        // Single series
        return [
            'labels' => $labels,
            'series' => [
                [
                    'name' => $yAxis,
                    'data' => $data->pluck($yAxis)->toArray(),
                ]
            ],
        ];
    }

    private function getChartOptions(string $type, array $config): array
    {
        $baseOptions = [
            'tooltip' => [
                'trigger' => 'axis',
            ],
            'legend' => [
                'data' => [],
            ],
            'xAxis' => [
                'type' => 'category',
            ],
            'yAxis' => [
                'type' => 'value',
            ],
            'series' => [],
        ];

        return match ($type) {
            'bar' => $this->getBarOptions($baseOptions, $config),
            'line' => $this->getLineOptions($baseOptions, $config),
            'pie' => $this->getPieOptions($config),
            'donut' => $this->getDonutOptions($config),
            'area' => $this->getAreaOptions($baseOptions, $config),
            'scatter' => $this->getScatterOptions($baseOptions, $config),
            default => $baseOptions,
        };
    }

    private function getBarOptions(array $base, array $config): array
    {
        $base['series'] = [
            [
                'type' => 'bar',
                'barWidth' => '60%',
            ]
        ];

        if ($config['horizontal'] ?? false) {
            // Swap axes for horizontal bar
            [$base['xAxis'], $base['yAxis']] = [$base['yAxis'], $base['xAxis']];
        }

        return $base;
    }

    private function getLineOptions(array $base, array $config): array
    {
        $base['series'] = [
            [
                'type' => 'line',
                'smooth' => $config['smooth'] ?? true,
            ]
        ];

        return $base;
    }

    private function getPieOptions(array $config): array
    {
        return [
            'tooltip' => [
                'trigger' => 'item',
            ],
            'legend' => [
                'orient' => 'vertical',
                'right' => 'right',
            ],
            'series' => [
                [
                    'type' => 'pie',
                    'radius' => '70%',
                    'center' => ['40%', '50%'],
                ]
            ],
        ];
    }

    private function getDonutOptions(array $config): array
    {
        $options = $this->getPieOptions($config);
        $options['series'][0]['radius'] = ['40%', '70%'];

        return $options;
    }

    private function getAreaOptions(array $base, array $config): array
    {
        $base['series'] = [
            [
                'type' => 'line',
                'smooth' => true,
                'areaStyle' => new \stdClass(),
            ]
        ];

        return $base;
    }

    private function getScatterOptions(array $base, array $config): array
    {
        $base['series'] = [
            [
                'type' => 'scatter',
                'symbolSize' => 10,
            ]
        ];

        return $base;
    }
}
