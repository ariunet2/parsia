<?php

namespace App\Http\Controllers\Crm;

use App\Crm\Ai\InquiryRunner;
use App\Crm\Ai\PersianQuestion;
use App\Crm\Reporting\ReportAccess;
use App\Models\CrmReportNotice;
use App\Models\Customer;
use App\Models\CustomerFollowUp;
use App\Models\CustomReport;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class AiInquiryController
{
    public function __construct(private InquiryRunner $runner) {}

    public function create(Request $request)
    {
        abort_unless(ReportAccess::canView($request->user()), 403);

        return view('crm.bi.ask', [
            'examples' => PersianQuestion::EXAMPLES,
            'answer' => null,
            'question' => '',
        ]);
    }

    public function store(Request $request)
    {
        $viewer = $request->user();
        abort_unless(ReportAccess::canView($viewer), 403);
        $question = $request->validate(['question' => ['required', 'string', 'max:500']])['question'];

        return view('crm.bi.ask', [
            'examples' => PersianQuestion::EXAMPLES,
            'question' => $question,
            'answer' => $this->runner->answer($viewer, $question),
        ]);
    }

    public function save(Request $request)
    {
        $viewer = $request->user();
        abort_unless(ReportAccess::canView($viewer), 403);
        $data = $request->validate([
            'title' => ['required', 'string', 'max:160'],
            'source' => ['required', 'string', 'max:40'],
            'config' => ['required', 'json'],
        ]);
        try {
            $decoded = json_decode($data['config'], true, 32, JSON_THROW_ON_ERROR);
            $config = \App\Crm\ReportBuilder\ReportDefinition::normalize($data['source'], is_array($decoded) ? $decoded : [], $viewer);
        } catch (ValidationException $exception) {
            return back()->withErrors($exception->errors());
        } catch (\JsonException) {
            return back()->withErrors(['config' => 'تعریف گزارش قابل ذخیره نیست.']);
        }
        $report = CustomReport::create([
            'name' => $data['title'],
            'description' => 'ساخته‌شده از سؤال فارسی',
            'data_source' => $data['source'],
            'config' => $config,
            'user_id' => $viewer->id,
        ]);
        CrmReportNotice::create([
            'user_id' => $viewer->id,
            'custom_report_id' => $report->id,
            'title' => $report->name,
            'notified_at' => CarbonImmutable::now('UTC'),
        ]);

        return redirect()->route('crm.reports.show', $report)->with('status', 'گزارش ذخیره شد و در اعلان‌ها هم هست.');
    }

    public function followUps(Request $request)
    {
        $viewer = $request->user();
        abort_unless(ReportAccess::canView($viewer), 403);
        $data = $request->validate([
            'customers' => ['required', 'array', 'max:100'],
            'customers.*' => ['integer'],
            'title' => ['required', 'string', 'max:200'],
        ]);
        $created = 0;
        $customers = Customer::query()->whereIn('id', $data['customers'])->get();
        foreach ($customers as $customer) {
            if (! ReportAccess::restrictCustomers(DB::table('customers as c')->where('c.id', $customer->id), $viewer)->exists()) {
                continue;
            }
            if (! Gate::forUser($viewer)->allows('crm.activity.create', $customer)) {
                continue;
            }
            CustomerFollowUp::create([
                'customer_id' => $customer->id,
                'assigned_user_id' => $viewer->id,
                'title' => $data['title'],
                'kind' => 'phone',
                'due_at' => CarbonImmutable::now('UTC')->addDay(),
                'priority' => 'important',
            ]);
            $created++;
        }

        return back()->with('status', $created > 0 ? "{$created} پیگیری ساخته شد." : 'برای این مشتری‌ها اجازهٔ ساخت پیگیری ندارید.');
    }
}
