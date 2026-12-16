# API گزارش‌های BI

همهٔ مسیرهای زیر با نشست کاربر (ورود به CRM) و هدر `Accept: application/json` فراخوانی می‌شوند. دسترسی با مجوز `crm.reports.view` کنترل و محدودهٔ دید مشتری هر کارشناس (همه/واگذارشده) روی همهٔ پاسخ‌ها اعمال می‌شود. پارامترهای فیلتر مشترک در همهٔ گزارش‌ها همان فیلتر `ReportFilter` است: `from` و `to` (میلادی YYYY-MM-DD، بازهٔ `[from, to)`)، `customer_id`، `customer_group`، `product_id`، `product_group`، `city`، `province`، `region` و `agent_id`. مقادیر خالی به‌صورت پیش‌فرض پر می‌شوند (از ابتدای سال شمسی تا امروز) و تاریخ‌ها به وقت تهران تفسیر می‌شوند.

## گزارش فروش

`GET /crm/bi/reports/sales` (نام مسیر: `crm.bi.reports.sales`)

- `view=summary` (پیش‌فرض): شاخص‌های دورهٔ جاری `current`، دورهٔ هم‌طول قبل `previous` و `change` برای هر شاخص. شاخص‌ها: `invoice_amount`، `return_amount` (برگشت با علامت مثبتِ نمایشی از جمع منفی)، `discount_amount`، `net_sales`، `invoice_count`، `quantity`، `weight_kg` و با مجوز `crm.sales.fields.profit.view` همچنین `gross_profit` و `margin_percent`.
- `view=series&granularity=day|month|year`: روند فروش شمسی؛ کلید `rows[].key` و برچسب فارسی `rows[].label`.
- `view=breakdown&dimension=customer|product|product_group|agent|region|city|province&limit=1..500&compare=1`: ردیف‌ها با `net_sales`، `share_percent` و در حالت `compare` مقدار دورهٔ قبل و `change`.

نمونه:

```http
GET /crm/bi/reports/sales?view=breakdown&dimension=product_group&from=2026-12-01&to=2026-12-31&compare=1
```

پاسخ همیشه `range` (بازهٔ ISO به وقت UTC) و `view` را برمی‌گرداند تا فراخوانی قابل بازبینی باشد.

## گزارش خرید و سودآوری

`GET /crm/bi/reports/purchase` (نام مسیر: `crm.bi.reports.purchase`) — نیازمند مجوز `crm.sales.fields.purchase_cost.view` در کنار `crm.reports.view`. دید خرید وابسته به مشتری نیست و برای همهٔ دارندگان مجوز یکسان است.

- `view=summary` (پیش‌فرض): `invoice_amount`، `return_amount`، `discount_amount`، `net_purchase`، `invoice_count`، `quantity`، `weight_kg` و `avg_unit_price` (میانگین موزون = خالص خرید بر تعداد) برای دورهٔ جاری، دورهٔ قبل و تغییرها.
- `view=breakdown&dimension=product|supplier|product_group&limit&compare`: سهم از خالص خرید و مقایسهٔ دوره‌ای.
- `view=price-trend&granularity=month|day|year`: روند میانگین موزون قیمت خرید.
- `view=product-price-trends&limit`: برای کالاهای پر خرید، سری ماهانهٔ میانگین قیمت خرید در `months`.
- `view=versus-sales&limit`: به تفکیک کالا، `net_purchase`، `net_sales` (با محدودهٔ دید مشتری کاربر) و تفاوت آن دو.
- `view=profitability&dimension=product|customer|product_group&compare`: سود ناخالص و حاشیهٔ سود از سمت فروش؛ نیازمند مجوز `crm.sales.fields.profit.view`.

## گزارش مشتریان

`GET /crm/bi/reports/customers` (نام مسیر: `crm.bi.reports.customers`) — هر ردیف شامل `net_sales`، `invoice_count`، `average_order_value`، `quantity`، `distinct_products` (تنوع سبد)، `interval_days` (میانگین فاصلهٔ خریدها در روز)، `first/last_purchase_at`، `days_since_last_purchase`، `is_new`، `is_returning`، `previous_net_sales`، `change` و `movement` است. `movement` یکی از `increasing`، `decreasing`، `flat`، `new`، `returning` یا `no_purchase` است؛ آستانهٔ تشخیص افزایش/کاهش ۱۰٪ نسبی است. با مجوز سود، `gross_profit` و `margin_percent` هم افزوده می‌شود.

- `view=rows` (پیش‌فرض): همهٔ مشتریان قابل‌دیدن مرتب بر پایهٔ `metric=net_sales|gross_profit`؛ مشتریان بدون خرید مقدار صفر دارند.
- `view=top`: فقط خریداران مرتب بر پایهٔ متریک.
- `view=no-purchase`: مشتریان بدون خرید در دوره با روزهای گذشته از آخرین خرید.
- `view=movement&direction=increasing|decreasing`.
- `view=pareto`: مرتب با `rank`، `cumulative_share_percent` و پرچم `in_first_80_percent`.

## تحلیل رفتار RFM و مناسبتی

`GET /crm/bi/reports/rfm` (نام مسیر: `crm.bi.reports.rfm`) — پنجرهٔ سنجش همان بازهٔ فیلتر است؛ تحلیل فصلی مستقل از بازه، روی ۲۴ ماه پایانی تا پایان بازه انجام می‌شود.

- `view=segments` (پیش‌فرض): هر مشتری با `recency_days` (روز از آخرین خرید تا پایان بازه)، `frequency`، `monetary`، امتیازهای ۱ تا ۵ (`r`، `f`، `m`)، `rfm`، گروه رفتاری `segment` و اقدام پیشنهادی `suggested_action`. گروه‌ها و اقدام‌ها: ارزشمند (خدمات ویژه و افزایش تنوع سبد)، وفادار (معرفی محصول مکمل)، جدید (پیگیری خرید دوم)، مستعد رشد (بررسی افزایش تنوع سبد و محصول مکمل)، در معرض ریزش (بررسی کاهش خرید و تماس نگهدارنده)، ازدست‌رفته (تماس برای بازگشت مشتری)، فصلی (تماس پیش از فصل خرید) و پایدار (حفظ ارتباط دوره‌ای). مشتریان بدون خرید در گروه ازدست‌رفته می‌مانند.
- `view=counts`: شمار مشتریان هر گروه.
- `view=seasonal`: سهم هر ماه شمسی از خرید (`month_shares`)، ماه اوج (`peak_month`)، پرچم `is_seasonal` (سهم اوج ≥ آستانهٔ `crm.bi.seasonal_peak_share`، پیش‌فرض ۵۰٪)، سهم پنجره‌های مناسبتی در `occasions`، فاصلهٔ خریدها و تنوع سبد.
- `view=occasions`: پنجره‌های مناسبتی پیکربندی‌شده در `crm.bi.occasions` (یلدا: آذر؛ نوروز: اسفند و فروردین؛ رمضان: پنجرهٔ تقریبی که هر سال باید با تقویم تنظیم شود).
