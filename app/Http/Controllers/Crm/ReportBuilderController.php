<?php

namespace App\Http\Controllers\Crm;

use App\Crm\ReportBuilder\ReportEngine;
use App\Crm\ReportBuilder\Templates\TemplateRegistry;
use App\Http\Controllers\Controller;
use App\Models\CustomReport;
use App\Models\ReportPublicLink;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class ReportBuilderController extends Controller
{
    public function __construct(
        private ReportEngine $engine,
        private TemplateRegistry $templates
    ) {}

    public function index()
    {
        $reports = CustomReport::where('user_id', Auth::id())
            ->orWhere('is_shared', true)
            ->orWhereHas('shares', fn($q) => $q->where('user_id', Auth::id()))
            ->latest()
            ->get();

        return view('crm.reports.index', compact('reports'));
    }

    public function create()
    {
        $templates = $this->templates->all();
        $dataSources = $this->getAvailableDataSources();

        return view('crm.reports.create', compact('templates', 'dataSources'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'data_source' => 'required|string',
            'config' => 'required|array',
        ]);

        $report = CustomReport::create([
            ...$validated,
            'user_id' => Auth::id(),
        ]);

        return response()->json([
            'success' => true,
            'report' => $report,
            'message' => 'گزارش با موفقیت ذخیره شد',
        ]);
    }

    public function show(CustomReport $report)
    {
        $this->authorize('view', $report);

        $data = $this->engine->execute($report);

        return view('crm.reports.show', compact('report', 'data'));
    }

    public function edit(CustomReport $report)
    {
        $this->authorize('update', $report);

        $templates = $this->templates->all();
        $dataSources = $this->getAvailableDataSources();

        return view('crm.reports.edit', compact('report', 'templates', 'dataSources'));
    }

    public function update(Request $request, CustomReport $report)
    {
        $this->authorize('update', $report);

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'data_source' => 'required|string',
            'config' => 'required|array',
        ]);

        $report->update($validated);

        return response()->json([
            'success' => true,
            'report' => $report,
            'message' => 'گزارش با موفقیت بروزرسانی شد',
        ]);
    }

    public function destroy(CustomReport $report)
    {
        $this->authorize('delete', $report);

        $report->delete();

        return response()->json([
            'success' => true,
            'message' => 'گزارش با موفقیت حذف شد',
        ]);
    }

    public function preview(Request $request)
    {
        $config = $request->validate([
            'data_source' => 'required|string',
            'config' => 'required|array',
        ]);

        $data = $this->engine->preview($config['config']);

        return response()->json([
            'success' => true,
            'data' => $data,
        ]);
    }

    public function templates()
    {
        return response()->json([
            'templates' => $this->templates->all(),
        ]);
    }

    public function loadTemplate(string $key)
    {
        $template = $this->templates->get($key);

        if (!$template) {
            return response()->json([
                'success' => false,
                'message' => 'قالب یافت نشد',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'template' => $template->toArray(),
        ]);
    }

    public function export(Request $request, CustomReport $report)
    {
        $this->authorize('view', $report);

        $format = $request->input('format', 'excel');

        $filePath = $this->engine->export($report, $format);

        return response()->download($filePath)->deleteFileAfterSend();
    }

    public function share(Request $request, CustomReport $report)
    {
        $this->authorize('update', $report);

        $validated = $request->validate([
            'users' => 'required|array',
            'users.*' => 'exists:users,id',
            'permission' => 'required|in:view,edit',
        ]);

        foreach ($validated['users'] as $userId) {
            $report->shares()->updateOrCreate(
                ['user_id' => $userId],
                ['permission' => $validated['permission']]
            );
        }

        return response()->json([
            'success' => true,
            'message' => 'گزارش با موفقیت به اشتراک گذاشته شد',
        ]);
    }

    public function createPublicLink(Request $request, CustomReport $report)
    {
        $this->authorize('update', $report);

        $validated = $request->validate([
            'expires_in_days' => 'nullable|integer|min:1|max:365',
        ]);

        $expiresAt = $validated['expires_in_days'] 
            ? now()->addDays($validated['expires_in_days'])
            : null;

        $link = $report->publicLinks()->create([
            'token' => ReportPublicLink::generateToken(),
            'expires_at' => $expiresAt,
        ]);

        return response()->json([
            'success' => true,
            'link' => [
                'url' => route('reports.public', $link->token),
                'expires_at' => $link->expires_at,
            ],
        ]);
    }

    public function viewPublic(string $token)
    {
        $link = ReportPublicLink::where('token', $token)->firstOrFail();

        if ($link->isExpired()) {
            abort(410, 'این لینک منقضی شده است');
        }

        $link->incrementViewCount();

        $report = $link->report;
        $data = $this->engine->execute($report);

        return view('crm.reports.public', compact('report', 'data'));
    }

    public function getFields(string $dataSource)
    {
        $fields = match ($dataSource) {
            'sales' => [
                ['field' => 'id', 'label' => 'شناسه', 'type' => 'number'],
                ['field' => 'customer_name', 'label' => 'نام مشتری', 'type' => 'string'],
                ['field' => 'product_name', 'label' => 'نام محصول', 'type' => 'string'],
                ['field' => 'quantity', 'label' => 'تعداد', 'type' => 'number'],
                ['field' => 'unit_price', 'label' => 'قیمت واحد', 'type' => 'number'],
                ['field' => 'total_amount', 'label' => 'مبلغ کل', 'type' => 'number'],
                ['field' => 'discount', 'label' => 'تخفیف', 'type' => 'number'],
                ['field' => 'status', 'label' => 'وضعیت', 'type' => 'string'],
                ['field' => 'created_at', 'label' => 'تاریخ ثبت', 'type' => 'date'],
            ],
            'customers' => [
                ['field' => 'id', 'label' => 'شناسه', 'type' => 'number'],
                ['field' => 'name', 'label' => 'نام', 'type' => 'string'],
                ['field' => 'email', 'label' => 'ایمیل', 'type' => 'string'],
                ['field' => 'phone', 'label' => 'تلفن', 'type' => 'string'],
                ['field' => 'city', 'label' => 'شهر', 'type' => 'string'],
                ['field' => 'total_purchases', 'label' => 'مجموع خرید', 'type' => 'number'],
                ['field' => 'last_purchase_date', 'label' => 'آخرین خرید', 'type' => 'date'],
                ['field' => 'created_at', 'label' => 'تاریخ ثبت', 'type' => 'date'],
            ],
            'products' => [
                ['field' => 'id', 'label' => 'شناسه', 'type' => 'number'],
                ['field' => 'name', 'label' => 'نام محصول', 'type' => 'string'],
                ['field' => 'sku', 'label' => 'کد محصول', 'type' => 'string'],
                ['field' => 'category', 'label' => 'دسته‌بندی', 'type' => 'string'],
                ['field' => 'price', 'label' => 'قیمت', 'type' => 'number'],
                ['field' => 'stock', 'label' => 'موجودی', 'type' => 'number'],
                ['field' => 'created_at', 'label' => 'تاریخ ثبت', 'type' => 'date'],
            ],
            default => [],
        };

        return response()->json(['fields' => $fields]);
    }

    private function getAvailableDataSources(): array
    {
        return [
            ['key' => 'sales', 'label' => 'فروش', 'icon' => 'chart-line'],
            ['key' => 'customers', 'label' => 'مشتریان', 'icon' => 'users'],
            ['key' => 'products', 'label' => 'محصولات', 'icon' => 'box'],
            ['key' => 'orders', 'label' => 'سفارشات', 'icon' => 'shopping-cart'],
        ];
    }
}
