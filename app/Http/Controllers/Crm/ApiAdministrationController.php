<?php

namespace App\Http\Controllers\Crm;

use App\Crm\Administration\AlmasCommerceSync;
use App\Crm\Administration\AlmasInventorySync;
use App\Models\AccountingSyncRun;
use App\Support\ActivityAudit;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class ApiAdministrationController
{
    public function index(): View
    {
        $settings = DB::table('crm_almas_settings')->where('id', 1)->first();
        $almasSource = DB::table('accounting_sources')->where('key', 'almas')->first();
        $failureCodes = $this->almasFailureCodes();
        $commerceViews = array_filter(config('almas.commerce.views', []), fn ($view): bool => is_string($view) && trim($view) !== '');

        return view('crm.administration.api', [
            'enabled' => (bool) DB::table('crm_api_settings')->where('id', 1)->value('enabled'),
            'almasSettings' => [
                'server_url' => $settings?->server_url ?? config('almas.trusted_base_url'),
                'server_url_configured' => is_string($settings?->server_url) && trim($settings->server_url) !== '',
                'sync_interval_minutes' => (int) ($settings?->sync_interval_minutes ?? 60),
                'auth_type' => $settings?->auth_type ?? 'none',
                'auth_username' => $settings?->auth_username,
                'has_secret' => $settings?->auth_secret !== null && $settings?->auth_secret !== '',
            ],
            'almasRuns' => $almasSource === null
                ? collect()
                : AccountingSyncRun::query()
                    ->where('accounting_source_id', $almasSource->id)
                    ->where('dataset', 'inventory_003')
                    ->orderByDesc('started_at')
                    ->limit(10)
                    ->get(),
            'almasLastSuccess' => $almasSource === null
                ? null
                : AccountingSyncRun::query()
                    ->where('accounting_source_id', $almasSource->id)
                    ->where('dataset', 'inventory_003')
                    ->whereNull('failure_code')
                    ->whereNotNull('finished_at')
                    ->orderByDesc('finished_at')
                    ->first(),
            'almasErrors' => session('almasErrors', []),
            'almasFailureCodes' => $failureCodes,
            'almasCommerceRuns' => $almasSource === null
                ? collect()
                : AccountingSyncRun::query()
                    ->where('accounting_source_id', $almasSource->id)
                    ->where('dataset', 'commerce')
                    ->orderByDesc('started_at')
                    ->limit(10)
                    ->get(),
            'almasCommerceLastSuccess' => $almasSource === null || $commerceViews === []
                ? null
                : AccountingSyncRun::query()
                    ->where('accounting_source_id', $almasSource->id)
                    ->where('dataset', 'commerce')
                    ->whereNull('failure_code')
                    ->whereNotNull('finished_at')
                    ->orderByDesc('finished_at')
                    ->first(),
            'almasCommerceViewsConfigured' => $commerceViews !== [],
        ]);
    }

    public function updateAlmas(Request $request): RedirectResponse
    {
        // Keep the credential available for validation/storage, but remove it from
        // the request before Laravel can flash old input after a validation error.
        $secret = $request->input('auth_secret');
        $submittedServerUrl = $request->input('server_url');
        $request->request->remove('auth_secret');
        $request->request->remove('server_url');

        $validator = Validator::make(
            array_merge($request->all(), ['auth_secret' => $secret, 'server_url' => $submittedServerUrl]),
            [
                'server_url' => [
                    'nullable', 'string', 'max:2048',
                    function (string $attribute, mixed $value, \Closure $fail): void {
                        if ($value === null || trim((string) $value) === '') {
                            return;
                        }

                        $parts = parse_url(trim((string) $value));
                        if ($parts === false
                            || ! isset($parts['scheme'], $parts['host'])
                            || ! in_array(strtolower($parts['scheme']), ['http', 'https'], true)
                            || isset($parts['user'])
                            || isset($parts['pass'])) {
                            $fail('نشانی باید یک URL معتبر HTTP یا HTTPS بدون اطلاعات ورود باشد.');
                        }
                    },
                ],
                'sync_interval_minutes' => ['required', 'integer', 'between:1,1440'],
                'auth_type' => ['required', 'in:none,bearer,basic'],
                'auth_username' => ['nullable', 'string', 'max:255'],
                'auth_secret' => ['nullable', 'string', 'max:4096'],
            ],
            [
                'sync_interval_minutes.required' => 'بازه همگام‌سازی الزامی است.',
                'sync_interval_minutes.integer' => 'بازه همگام‌سازی باید عدد صحیح باشد.',
                'sync_interval_minutes.between' => 'بازه همگام‌سازی باید بین ۱ تا ۱۴۴۰ دقیقه باشد.',
                'auth_type.required' => 'روش احراز هویت را انتخاب کنید.',
                'auth_type.in' => 'روش احراز هویت انتخاب‌شده معتبر نیست.',
                'auth_username.max' => 'نام کاربری نباید بیشتر از ۲۵۵ نویسه باشد.',
                'auth_secret.max' => 'رمز نباید بیشتر از ۴۰۹۶ نویسه باشد.',
            ],
            [
                'server_url' => 'نشانی سرور',
                'sync_interval_minutes' => 'بازه همگام‌سازی',
                'auth_type' => 'روش احراز هویت',
                'auth_username' => 'نام کاربری',
                'auth_secret' => 'رمز',
            ]
        );

        $validator->after(function ($validator) use ($request, $submittedServerUrl): void {
            $url = rtrim(trim((string) ($submittedServerUrl ?? '')), '/');
            $trusted = rtrim((string) config('almas.trusted_base_url'), '/');
            if ($url !== '' && ! hash_equals($trusted, $url)) {
                $validator->errors()->add('server_url', 'نشانی سرور باید با نشانی مجاز تنظیم‌شده مطابقت داشته باشد.');
            }
            if ($url !== '' && $request->input('auth_type') !== 'none'
                && strtolower((string) parse_url($url, PHP_URL_SCHEME)) !== 'https') {
                $validator->errors()->add('auth_type', 'برای استفاده از اطلاعات احراز هویت، نشانی سرور باید HTTPS باشد.');
            }
        });

        $input = $validator->validate();
        $serverUrl = trim((string) ($input['server_url'] ?? ''));
        $username = trim((string) ($input['auth_username'] ?? ''));
        $providedSecret = trim((string) ($input['auth_secret'] ?? ''));

        DB::transaction(function () use ($input, $serverUrl, $username, $providedSecret): void {
            $current = DB::table('crm_almas_settings')->where('id', 1)->lockForUpdate()->first();
            abort_if($current === null, 503);

            $secretCiphertext = $current->auth_secret;
            if ($input['auth_type'] !== $current->auth_type) {
                $secretCiphertext = null;
            }
            if ($input['auth_type'] === 'none') {
                $secretCiphertext = null;
            } elseif ($providedSecret !== '') {
                $secretCiphertext = Crypt::encryptString($providedSecret);
            }

            $values = [
                'server_url' => $serverUrl === '' ? null : $serverUrl,
                'sync_interval_minutes' => (int) $input['sync_interval_minutes'],
                'auth_type' => $input['auth_type'],
                'auth_username' => $username === '' ? null : $username,
                'auth_secret' => $secretCiphertext,
            ];

            $changed = false;
            foreach ($values as $column => $value) {
                if ($current->{$column} !== $value) {
                    $changed = true;
                    break;
                }
            }

            if ($changed) {
                DB::table('crm_almas_settings')->where('id', 1)->update($values);
                ActivityAudit::record('crm.almas.settings_updated', 'crm_almas_settings', 1);
            }
        });

        return redirect()->route('crm.admin.api.index')->with('status', 'تنظیمات اتصال Almas ذخیره شد.');
    }

    public function syncAlmas(AlmasInventorySync $sync): RedirectResponse
    {
        $result = $sync->handle(force: true);
        if ($result['success']) {
            return redirect()->route('crm.admin.api.index')->with('status', $result['message']);
        }

        return redirect()->route('crm.admin.api.index')->with('almasErrors', [
            'sync' => $result['message'],
        ]);
    }

    public function syncAlmasCommerce(AlmasCommerceSync $sync): RedirectResponse
    {
        $result = $sync->handle(force: true);
        if ($result['success']) {
            return redirect()->route('crm.admin.api.index')->with('status', $result['message']);
        }

        return redirect()->route('crm.admin.api.index')->with('almasErrors', [
            'commerceSync' => $result['message'],
        ]);
    }

    /** @return array<string, string> */
    private function almasFailureCodes(): array
    {
        return [
            'already_running' => 'همگام‌سازی دیگری در حال اجرا است.',
            'disabled' => 'همگام‌سازی تا زمان ذخیره نشانی مجاز سرور یا تنظیم viewهای تجاری غیرفعال است.',
            'not_due' => 'هنوز زمان همگام‌سازی برنامه‌ریزی‌شده نرسیده است.',
            'endpoint_not_trusted' => 'نشانی سرور تنظیم‌شده مجاز نیست.',
            'credentials_unavailable' => 'اطلاعات ذخیره‌شده احراز هویت در دسترس نیست.',
            'invalid_auth_configuration' => 'تنظیمات احراز هویت ناقص یا نامعتبر است.',
            'redirect_rejected' => 'سرور Almas درخواست را به نشانی دیگری هدایت کرد.',
            'remote_unavailable' => 'سرور Almas موقتاً در دسترس نیست.',
            'remote_rejected' => 'سرور Almas درخواست را نپذیرفت.',
            'response_too_large' => 'حجم پاسخ Almas از حد مجاز بیشتر است.',
            'invalid_json' => 'پاسخ Almas قالب JSON معتبری ندارد.',
            'invalid_payload' => 'ساختار پاسخ Almas پشتیبانی نمی‌شود.',
            'invalid_row' => 'پاسخ Almas شامل ردیف نامعتبر است.',
            'duplicate_product' => 'پاسخ Almas دارای کد تکراری است.',
            'empty_inventory' => 'پاسخ Almas برای انبار ۰۰۳ کالایی ندارد.',
            'sync_failed' => 'همگام‌سازی Almas انجام نشد. تنظیمات سرور، نگاشت ستون‌ها و تطبیق شناسه‌ها را بررسی کنید.',
        ];
    }

    public function update(Request $request): RedirectResponse
    {
        $input = $request->validate(['enabled' => ['required', 'boolean']]);

        DB::transaction(function () use ($input): void {
            $setting = DB::table('crm_api_settings')->where('id', 1);
            $enabled = (bool) $input['enabled'];
            $current = $setting->lockForUpdate()->first();
            abort_if($current === null, 503);

            if ((bool) $current->enabled !== $enabled) {
                $setting->update(['enabled' => $enabled]);
                ActivityAudit::record('crm.api.settings_updated', 'crm_api_settings', 1);
            }
        });

        return redirect()->route('crm.admin.api.index')->with('status', 'وضعیت API ذخیره شد.');
    }
}
