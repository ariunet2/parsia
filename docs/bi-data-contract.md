# قرارداد دادهٔ فروش و خرید برای گزارش‌های BI

این سند بند «فاکتور، قیمت و بهای تمام‌شده هنوز تعریف نشده‌اند» در `shared-database.md` را تکمیل می‌کند.

## جدول‌ها

| جدول | معنی |
| --- | --- |
| `sales_invoices` و `sales_invoice_lines` | فاکتور و برگشت فروش. کارشناس فروش در `assigned_user_id` است. |
| `purchase_invoices` و `purchase_invoice_lines` | فاکتور و برگشت خرید برای یک تأمین‌کننده. |
| `suppliers` | تأمین‌کننده با کد یکتا در محدودهٔ منبع حسابداری. |
| `products.weight_kg` | وزن واحد کالا به کیلوگرم برای گزارش فروش وزنی. مقدار خالی یعنی نامعلوم. |
| `customer_account_balances` | آخرین ماندهٔ حساب مشاهده‌شدهٔ هر مشتری در هر منبع حسابداری. مقدار مثبت بدهکاری مشتری و مقدار منفی اعتبار اوست. هر دریافت تازه مقدار و زمان `observed_at` قبلی را جایگزین می‌کند. |

## قواعد

- مبلغ‌ها به تومان و `decimal(18,2)` هستند. تعداد `decimal(15,3)` است.
- سند با `(accounting_source_id, external_id)` یکتاست. ورود مجدد، سند و همهٔ ردیف‌هایش را یک‌جا جایگزین می‌کند. این قاعده فقط برای ردیف‌های یک سند است و غیبت یک سند در پاسخ به معنی حذف آن نیست.
- `document_type` یکی از `invoice` یا `return` است. در برگشت، تعداد، تخفیف و مبلغ خالص **منفی یا صفر** ذخیره می‌شوند. در فاکتور، همه نامنفی‌اند. بنابراین جمع ساده، فروش خالص را می‌دهد.
- `status` یکی از `final` یا `cancelled` است. گزارش‌ها اسناد ابطال‌شده را کنار می‌گذارند.
- `net_amount` پس از تخفیف است. `cost_amount` بهای تمام‌شدهٔ کل ردیف فروش است و مقدار خالی یعنی نامعلوم. سود ناخالص فقط از ردیف‌هایی محاسبه می‌شود که بها دارند.
- `invoiced_at` به UTC ذخیره می‌شود. تبدیل به تاریخ شمسی در لایهٔ گزارش انجام می‌شود.
- ردیف فقط به کالای همان منبع حسابداری وصل می‌شود (کلید خارجی مرکب).

## نوشتن داده

همگام‌سازی حسابداری فقط از `App\Crm\Reporting\CommerceImporter` استفاده کند: `importSales()`، `importPurchase()` و `importCustomerBalance()`. ورودی و اعتبارسنجی علامت‌ها در همان کلاس است.

## منبع دادهٔ فایل‌محور نمونه

تا پیش از برقراری اتصال واقعی الماس، ورود دادهٔ تجاری برای توسعه و آزمون از `App\Crm\Reporting\ImportCommerce` با feed فایل‌محور `JsonCommerceFeed` انجام می‌شود. فایل باید پنج بخش `products`، `suppliers`، `sales`، `purchases` و `balances` داشته باشد:

- `products`: `code`، `name`، `group_code`، `group_name`، `unit` و `weight_kg` (اختیاری).
- `suppliers`: `code` و `name`.
- هر سند فروش: `external_id`، `number`، `customer` (شناسهٔ بیرونی مشتری ثبت‌شده در `customer_accounting_ids`)، `agent` (نام کاربری کارشناس، اختیاری)، `invoiced_at`، `document_type`، `status` و `lines` با `product` (کد کالا)، `quantity`، `unit_price`، `discount_amount`، `net_amount` و `cost_amount` (اختیاری، فقط فروش).
- هر سند خرید: مانند فروش با `supplier` (کد تأمین‌کننده) به‌جای `customer` و بدون `cost_amount`.
- هر ماندهٔ حساب: `customer`، `amount` و `observed_at`.

نمونهٔ آماده در `resources/fixtures/crm/commerce.json` است و با دستور `php artisan crm:demo-commerce` در محیط local یا testing وارد می‌شود. دادهٔ نمونه از همان منبع `crm-demo-file` فیکسچر مشتریان (`crm:demo`) استفاده می‌کند و شناسه‌های بیرونی مشتریان باید با همان فیکسچر هم‌خوان باشند؛ به همین دلیل دستور `crm:demo` باید پیش از آن اجرا شده باشد.

## ستون‌های تقویم

`sales_invoices` و `purchase_invoices` سه ستون `local_date` (روز میلادی به وقت تهران)، `jalali_year` و `jalali_month` دارند. `CommerceImporter` آن‌ها را از `invoiced_at` پر می‌کند و گزارش‌های روزانه، ماهانه و سالانه با گروه‌بندی روی همین ستون‌ها بدون وابستگی به تابع‌های تاریخ دیتابیس کار می‌کنند. فیلتر بازهٔ زمانی همچنان روی `invoiced_at` (UTC) است.
