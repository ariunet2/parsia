<?php

namespace App\Crm\Administration;

use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\Facades\Crypt;
use Throwable;

/**
 * کلاینت امن سربرگ Almas برای دریافت یک مجموعه‌داده:
 * تطبیق نشانی با سرور مجاز، اعتبارسنجی احراز هویت، بدون پیگیری تغییر مسیر،
 * حد حجم پاسخ و تلاش مجدد برای خطاهای گذرا.
 */
final class AlmasGateway
{
    public function __construct(private readonly HttpFactory $http) {}

    /**
     * ردیف‌های یک مسیر در سربرگ Almas را برمی‌گرداند.
     *
     * @param array<string, string> $query
     * @return array<int, mixed>
     */
    public function rows(?object $settings, string $path, array $query = []): array
    {
        $trustedBase = rtrim((string) config('almas.trusted_base_url'), '/');
        $configuredBase = rtrim(trim((string) ($settings?->server_url ?? '')), '/');
        $parts = parse_url($trustedBase);
        if ($trustedBase === '' || $parts === false || ! isset($parts['scheme'], $parts['host'])
            || ! in_array(strtolower($parts['scheme']), ['http', 'https'], true)
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])
            || ! hash_equals($trustedBase, $configuredBase)) {
            throw new AlmasSyncFailure('endpoint_not_trusted', 'نشانی سرویس با نشانی مجاز سرور مطابقت ندارد.');
        }

        $authType = (string) ($settings?->auth_type ?? 'none');
        $username = (string) ($settings?->auth_username ?? '');
        $secretCiphertext = $settings?->auth_secret;
        $secret = null;
        if ($secretCiphertext !== null && $secretCiphertext !== '') {
            try {
                $secret = Crypt::decryptString($secretCiphertext);
            } catch (Throwable) {
                throw new AlmasSyncFailure('credentials_unavailable', 'اطلاعات احراز هویت قابل استفاده نیست.');
            }
        }
        if (! in_array($authType, ['none', 'bearer', 'basic'], true)
            || ($authType !== 'none' && (strtolower($parts['scheme']) !== 'https' || $secret === null || $secret === ''))
            || ($authType === 'basic' && $username === '')) {
            throw new AlmasSyncFailure('invalid_auth_configuration', 'تنظیمات احراز هویت معتبر نیست.');
        }

        $headers = ['Accept' => 'application/json'];
        if ($authType === 'bearer') {
            $headers['Authorization'] = 'Bearer '.$secret;
        }

        $uri = $trustedBase.'/'.ltrim($path, '/');

        $attempts = max(1, min(3, (int) config('almas.retry_attempts', 3)));
        for ($attempt = 1; $attempt <= $attempts; $attempt++) {
            try {
                $request = $this->http
                    ->withOptions([
                        'allow_redirects' => false,
                        'connect_timeout' => (float) config('almas.connect_timeout_seconds', 5),
                        'verify' => true,
                        'stream' => true,
                    ])
                    ->timeout((float) config('almas.request_timeout_seconds', 15))
                    ->withHeaders($headers);
                if ($authType === 'basic') {
                    $request = $request->withBasicAuth($username, $secret);
                }
                $response = $request->get($uri, $query);
                $status = $response->status();
                if ($status >= 300 && $status < 400) {
                    throw new AlmasSyncFailure('redirect_rejected', 'سرویس Almas پاسخ تغییر مسیر داد و درخواست متوقف شد.');
                }
                if ($status === 429 || $status >= 500) {
                    if ($attempt < $attempts) {
                        usleep(200000 * $attempt);
                        continue;
                    }
                    throw new AlmasSyncFailure('remote_unavailable', 'سرویس Almas موقتاً در دسترس نیست.');
                }
                if ($status < 200 || $status >= 300) {
                    throw new AlmasSyncFailure('remote_rejected', 'سرویس Almas درخواست را نپذیرفت.');
                }

                $limit = max(1024, (int) config('almas.response_limit_bytes', 8 * 1024 * 1024));
                $body = $response->toPsrResponse()->getBody();
                $content = '';
                while (! $body->eof() && strlen($content) <= $limit) {
                    $content .= $body->read(min(65536, $limit + 1 - strlen($content)));
                }
                if (strlen($content) > $limit) {
                    throw new AlmasSyncFailure('response_too_large', 'پاسخ سرویس Almas از حد مجاز بزرگ‌تر است.');
                }
                $decoded = json_decode($content, true, 512, JSON_BIGINT_AS_STRING);
                if (json_last_error() !== JSON_ERROR_NONE) {
                    throw new AlmasSyncFailure('invalid_json', 'پاسخ سرویس Almas قابل خواندن نیست.');
                }
                if (is_array($decoded) && array_is_list($decoded)) {
                    return $decoded;
                }
                if (is_array($decoded)) {
                    foreach (['data', 'Data'] as $key) {
                        if (isset($decoded[$key]) && is_array($decoded[$key]) && array_is_list($decoded[$key])) {
                            return $decoded[$key];
                        }
                    }
                }
                throw new AlmasSyncFailure('invalid_payload', 'ساختار پاسخ سرویس Almas معتبر نیست.');
            } catch (AlmasSyncFailure $failure) {
                throw $failure;
            } catch (Throwable) {
                if ($attempt === $attempts) {
                    throw new AlmasSyncFailure('remote_unavailable', 'ارتباط با سرویس Almas برقرار نشد.');
                }
                usleep(200000 * $attempt);
            }
        }

        throw new AlmasSyncFailure('remote_unavailable', 'ارتباط با سرویس Almas برقرار نشد.');
    }
}
