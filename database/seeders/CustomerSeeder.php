<?php

namespace Database\Seeders;

use App\Crm\Activity\ActivityTime;
use App\Models\AccountingSource;
use App\Models\Customer;
use App\Models\CustomerAccountingId;
use App\Models\CustomerNote;
use App\Models\CustomerProfileOption;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;

class CustomerSeeder extends Seeder
{
    public const SOURCE_KEY = 'parsia-demo';

    public const SOURCE_NAME = 'داده نمونه پارسیا';

    /** @var list<string> */
    private const BUSINESS_TYPES = [
        'توزیع‌کننده',
        'خرده‌فروشی',
        'رستوران و کافه',
        'فروشگاه اینترنتی',
        'سازمانی',
    ];

    /** @var list<string> */
    private const TAGS = [
        'مشتری وفادار',
        'خریدار یلدا',
        'خریدار نوروزی',
        'نیازمند پیگیری',
    ];

    /** @var array<string, string> */
    private const FIELD_NAMES = [
        'economic_code' => 'کد اقتصادی',
        'branches' => 'تعداد شعبه',
        'last_visit' => 'تاریخ آخرین بازدید',
        'payment' => 'روش پرداخت ترجیحی',
    ];

    /** @var list<string> */
    private const PAYMENT_CHOICES = ['نقدی', 'کارت بانکی', 'چکی'];

    /** @var list<array{name: string, first: string, last: string, city: string, province: string, region: string, address: string, group: string, status: string}> */
    private const CUSTOMERS = [
        ['name' => 'آجیل و خشکبار پارسیان', 'first' => 'علی', 'last' => 'رضایی', 'city' => 'تهران', 'province' => 'تهران', 'region' => 'بازار بزرگ', 'address' => 'خیابان ۱۵ خرداد، پلاک ۱۲۴، واحد ۳', 'group' => 'عمده‌فروش', 'status' => 'فعال'],
        ['name' => 'سوپرمارکت هفت‌خوان', 'first' => 'مریم', 'last' => 'احمدی', 'city' => 'تهران', 'province' => 'تهران', 'region' => 'منطقه ۵', 'address' => 'بلوار اشرفی اصفهانی، نبش کوچه چهارم، پلاک ۸', 'group' => 'سوپرمارکت', 'status' => 'فعال'],
        ['name' => 'فروشگاه زنجیره‌ای مهرگان', 'first' => 'محمد', 'last' => 'حسینی', 'city' => 'اصفهان', 'province' => 'اصفهان', 'region' => 'مرکز شهر', 'address' => 'خیابان چهارباغ عباسی، مجتمع مهرگان، طبقه اول', 'group' => 'فروشگاه زنجیره‌ای', 'status' => 'در حال ارتباط'],
        ['name' => 'قنادی و شیرینی بهار', 'first' => 'زهرا', 'last' => 'کریمی', 'city' => 'شیراز', 'province' => 'فارس', 'region' => 'منطقه ۲', 'address' => 'بلوار زند، روبروی بیمارستان، پلاک ۴۵', 'group' => 'خرده‌فروش', 'status' => 'فعال'],
        ['name' => 'کافه‌رستوران شبنم', 'first' => 'رضا', 'last' => 'صادقی', 'city' => 'مشهد', 'province' => 'خراسان رضوی', 'region' => 'احمدآباد', 'address' => 'خیابان احمدآباد، نبش کوچه هشتم، پلاک ۲۱', 'group' => 'مشتری سازمانی', 'status' => 'جدید'],
        ['name' => 'آجیل‌فروشی شب یلدا', 'first' => 'نگار', 'last' => 'موسوی', 'city' => 'تبریز', 'province' => 'آذربایجان شرقی', 'region' => 'ولیعصر', 'address' => 'خیابان ولیعصر، پاساژ آرام، مغازه ۱۷', 'group' => 'آجیل‌فروشی', 'status' => 'فعال'],
        ['name' => 'هایپر مارکت آفتاب', 'first' => 'حسن', 'last' => 'جعفری', 'city' => 'کرج', 'province' => 'البرز', 'region' => 'عظیمیه', 'address' => 'میدان مهران، بلوار اصلی، پلاک ۹۰', 'group' => 'سوپرمارکت', 'status' => 'در حال ارتباط'],
        ['name' => 'توزیع مواد غذایی سپید', 'first' => 'فاطمه', 'last' => 'نوری', 'city' => 'اهواز', 'province' => 'خوزستان', 'region' => 'کیانپارس', 'address' => 'خیابان اصلی کیانپارس، ساختمان سپید، طبقه ۲', 'group' => 'عمده‌فروش', 'status' => 'فعال'],
        ['name' => 'فروشگاه اینترنتی سبد سبز', 'first' => 'سعید', 'last' => 'مرادی', 'city' => 'تهران', 'province' => 'تهران', 'region' => 'سعادت‌آباد', 'address' => 'بلوار سعادت‌آباد، مرکز تجاری سبز، واحد ۱۱', 'group' => 'خرده‌فروش', 'status' => 'جدید'],
        ['name' => 'مرکز خرید نگین', 'first' => 'الهام', 'last' => 'شریفی', 'city' => 'قم', 'province' => 'قم', 'region' => 'صفاشهر', 'address' => 'بلوار امین، مجتمع تجاری نگین، طبقه همکف', 'group' => 'فروشگاه زنجیره‌ای', 'status' => 'فعال'],
        ['name' => 'شیرینی‌سرای گلستان', 'first' => 'اکبر', 'last' => 'قلی‌زاده', 'city' => 'گرگان', 'province' => 'گلستان', 'region' => 'مرکز شهر', 'address' => 'خیابان شهید بهشتی، پلاک ۲۷', 'group' => 'خرده‌فروش', 'status' => 'غیرفعال'],
        ['name' => 'رستوران باغ ایرانی', 'first' => 'نرگس', 'last' => 'عباسی', 'city' => 'یزد', 'province' => 'یزد', 'region' => 'صفائیه', 'address' => 'بلوار جمهوری، باغ ایرانی، ورودی اصلی', 'group' => 'مشتری سازمانی', 'status' => 'در حال ارتباط'],
        ['name' => 'آجیل و سوغات آرام', 'first' => 'مجید', 'last' => 'فرهادی', 'city' => 'رشت', 'province' => 'گیلان', 'region' => 'گلسار', 'address' => 'بلوار گلسار، نبش خیابان ۸۷، پلاک ۵', 'group' => 'آجیل‌فروشی', 'status' => 'فعال'],
        ['name' => 'سوپر مارکت امید', 'first' => 'سمیرا', 'last' => 'کاظمی', 'city' => 'کرمان', 'province' => 'کرمان', 'region' => 'سراسیاب', 'address' => 'خیابان سراسیاب، چهارراه اصلی، پلاک ۴۸', 'group' => 'سوپرمارکت', 'status' => 'جدید'],
        ['name' => 'شرکت پخش آفتاب شرق', 'first' => 'بهروز', 'last' => 'طاهری', 'city' => 'مشهد', 'province' => 'خراسان رضوی', 'region' => 'قاسم‌آباد', 'address' => 'بلوار قاسم‌آباد، شهرک اداری، ساختمان آفتاب', 'group' => 'عمده‌فروش', 'status' => 'فعال'],
        ['name' => 'کافه کتاب نارنج', 'first' => 'آزاده', 'last' => 'رحمانی', 'city' => 'همدان', 'province' => 'همدان', 'region' => 'بوعلی', 'address' => 'خیابان بوعلی، جنب کتابخانه مرکزی، پلاک ۹', 'group' => 'مشتری سازمانی', 'status' => 'در حال ارتباط'],
        ['name' => 'فروشگاه محصولات ارگانیک رویش', 'first' => 'پیمان', 'last' => 'اسدی', 'city' => 'اصفهان', 'province' => 'اصفهان', 'region' => 'شریعتی', 'address' => 'خیابان شریعتی، پلاک ۱۵۶، فروشگاه رویش', 'group' => 'خرده‌فروش', 'status' => 'فعال'],
        ['name' => 'بازرگانی خشکبار جنوب', 'first' => 'یاسر', 'last' => 'بهرامی', 'city' => 'بندرعباس', 'province' => 'هرمزگان', 'region' => 'مرکز شهر', 'address' => 'بلوار طالقانی، ساختمان تجاری جنوب، واحد ۴', 'group' => 'عمده‌فروش', 'status' => 'فعال'],
        ['name' => 'سوپرمارکت ستاره', 'first' => 'لیلا', 'last' => 'خسروی', 'city' => 'اراک', 'province' => 'مرکزی', 'region' => 'محسنی', 'address' => 'خیابان محسنی، نبش کوچه دوم، پلاک ۳۳', 'group' => 'سوپرمارکت', 'status' => 'غیرفعال'],
        ['name' => 'تالار پذیرایی قصر آیینه', 'first' => 'کامران', 'last' => 'زمانی', 'city' => 'کرمانشاه', 'province' => 'کرمانشاه', 'region' => 'فرهنگیان', 'address' => 'بلوار فرهنگیان، جنب پارک، پلاک ۱۰۱', 'group' => 'مشتری سازمانی', 'status' => 'در حال ارتباط'],
        ['name' => 'فروشگاه زنجیره‌ای افق', 'first' => 'شبنم', 'last' => 'رستمی', 'city' => 'زنجان', 'province' => 'زنجان', 'region' => 'سعدی', 'address' => 'خیابان سعدی شمالی، مجتمع افق، طبقه اول', 'group' => 'فروشگاه زنجیره‌ای', 'status' => 'جدید'],
        ['name' => 'خشکبار و عطاری صبا', 'first' => 'فرهاد', 'last' => 'محمودی', 'city' => 'سنندج', 'province' => 'کردستان', 'region' => 'آبیدر', 'address' => 'بلوار آبیدر، پلاک ۳۸، مغازه صبا', 'group' => 'آجیل‌فروشی', 'status' => 'فعال'],
        ['name' => 'کافه شیرینی ونک', 'first' => 'هدیه', 'last' => 'اکبری', 'city' => 'تهران', 'province' => 'تهران', 'region' => 'ونک', 'address' => 'میدان ونک، خیابان ملاصدرا، پلاک ۲۲', 'group' => 'خرده‌فروش', 'status' => 'در حال ارتباط'],
        ['name' => 'پخش سراسری کالای پارس', 'first' => 'مسعود', 'last' => 'سلطانی', 'city' => 'تبریز', 'province' => 'آذربایجان شرقی', 'region' => 'باغمیشه', 'address' => 'بلوار باغمیشه، شهرک صنایع غذایی، انبار مرکزی', 'group' => 'عمده‌فروش', 'status' => 'فعال'],
    ];

    public static function source(): AccountingSource
    {
        return AccountingSource::query()->updateOrCreate(
            ['key' => self::SOURCE_KEY],
            ['name' => self::SOURCE_NAME],
        );
    }

    public function run(): void
    {
        $source = self::source();
        $agents = User::query()
            ->whereHas('roles', fn ($query) => $query->where('key', 'sales_agent'))
            ->orderBy('phone')
            ->get()
            ->values();

        if ($agents->isEmpty()) {
            return;
        }

        $optionIds = $this->ensureProfileOptions();
        $today = CarbonImmutable::now(ActivityTime::TIMEZONE)->startOfDay();
        $paymentChoices = self::PAYMENT_CHOICES;

        foreach (self::CUSTOMERS as $index => $row) {
            $agent = $agents[$index % $agents->count()];
            $mobile = sprintf('091210000%02d', $index + 1);
            $businessType = self::BUSINESS_TYPES[$index % count(self::BUSINESS_TYPES)];

            $tagNames = [];
            if ($index % 2 === 0) {
                $tagNames[] = self::TAGS[0];
            }
            if ($index % 3 === 0) {
                $tagNames[] = self::TAGS[1];
            }
            if ($index % 4 === 0) {
                $tagNames[] = self::TAGS[2];
            }
            if ($index % 5 === 0) {
                $tagNames[] = self::TAGS[3];
            }

            $profile = [
                'business_type' => $optionIds['business_type'][$businessType] ?? null,
                'customer_group' => $optionIds['customer_group'][$row['group']] ?? null,
                'relationship_status' => $optionIds['relationship_status'][$row['status']] ?? null,
                'tags' => array_values(array_filter(array_map(
                    fn (string $name): ?int => $optionIds['tag'][$name] ?? null,
                    array_unique($tagNames),
                ))),
                'fields' => [
                    $optionIds['field'][self::FIELD_NAMES['economic_code']] => sprintf('411%09d', 100000000 + ($index * 137)),
                    $optionIds['field'][self::FIELD_NAMES['branches']] => (string) (1 + ($index % 6)),
                    $optionIds['field'][self::FIELD_NAMES['last_visit']] => $today->subDays(($index % 14) + 1)->format('Y-m-d'),
                    $optionIds['field'][self::FIELD_NAMES['payment']] => $paymentChoices[$index % count($paymentChoices)],
                ],
            ];

            $customer = Customer::query()->updateOrCreate(
                ['mobile' => $mobile],
                [
                    'display_name' => $row['name'],
                    'first_name' => $row['first'],
                    'last_name' => $row['last'],
                    'company_name' => $row['name'],
                    'phone' => $mobile,
                    'city' => $row['city'],
                    'province' => $row['province'],
                    'region' => $row['region'],
                    'address' => $row['address'],
                    'assigned_user_id' => $agent->id,
                    'profile' => $profile,
                ],
            );

            CustomerAccountingId::query()->updateOrCreate(
                ['accounting_source_id' => $source->id, 'external_id' => sprintf('PD-C%03d', $index + 1)],
                ['customer_id' => $customer->id],
            );

            CustomerNote::query()->firstOrCreate(
                [
                    'customer_id' => $customer->id,
                    'author_id' => $agent->id,
                    'body' => 'یادداشت نمونه: مشتری در گروه «'.$row['group'].'» قرار دارد و پیگیری دوره‌ای فروش برای او انجام می‌شود.',
                ],
            );
        }
    }

    /** @return array<string, array<string, int>> */
    private function ensureProfileOptions(): array
    {
        foreach (self::BUSINESS_TYPES as $name) {
            CustomerProfileOption::query()->firstOrCreate(
                ['kind' => 'business_type', 'name' => $name],
                ['is_active' => true],
            );
        }

        foreach (self::TAGS as $name) {
            CustomerProfileOption::query()->firstOrCreate(
                ['kind' => 'tag', 'name' => $name],
                ['is_active' => true],
            );
        }

        foreach (self::FIELD_NAMES as $key => $name) {
            $attributes = ['is_active' => true, 'is_required' => false];
            if ($key === 'payment') {
                $attributes['field_type'] = 'select';
                $attributes['choices'] = self::PAYMENT_CHOICES;
            } elseif ($key === 'branches') {
                $attributes['field_type'] = 'number';
            } elseif ($key === 'last_visit') {
                $attributes['field_type'] = 'date';
            } else {
                $attributes['field_type'] = 'text';
            }

            CustomerProfileOption::query()->firstOrCreate(
                ['kind' => 'field', 'name' => $name],
                $attributes,
            );
        }

        $options = CustomerProfileOption::query()
            ->whereIn('kind', ['business_type', 'customer_group', 'relationship_status', 'tag', 'field'])
            ->where('is_active', true)
            ->get();

        $result = [];
        foreach ($options as $option) {
            $result[$option->kind][$option->name] = (int) $option->id;
        }

        return $result;
    }
}
