@extends('layouts.crm')

@section('title', 'داشبورد فروش | پارسیا پرو')
@section('heading', 'داشبورد فروش')

@section('content')
    <div class="crm-dashboard">
        <section class="crm-dashboard-intro" aria-label="خلاصه امروز">
            <div>
                <p class="crm-eyebrow">نمای کلی عملکرد</p>
                <h2>سلام، به فضای فروش خوش آمدید</h2>
                <p>وضعیت مشتریان، فرصت‌ها و پیگیری‌های تیم را یک‌جا دنبال کنید.</p>
            </div>
            <a class="crm-dashboard-link" href="{{ route('crm.customers.index') }}">
                مشاهده مشتریان <span aria-hidden="true">←</span>
            </a>
        </section>

        <section class="crm-dashboard-stats" aria-label="شاخص‌های کلیدی">
            <article class="crm-stat-card crm-stat-card-primary">
                <div class="crm-stat-top"><span>پیگیری امروز</span><span class="crm-stat-icon" aria-hidden="true">◷</span></div>
                <strong>۵</strong>
                <small><span class="crm-trend-up">۲ مورد</span> باقی‌مانده برای امروز</small>
            </article>
            <article class="crm-stat-card crm-stat-card-alert">
                <div class="crm-stat-top"><span>پیگیری معوق</span><span class="crm-stat-icon" aria-hidden="true">!</span></div>
                <strong>۲</strong>
                <small>نیازمند رسیدگی در اولین فرصت</small>
            </article>
            <article class="crm-stat-card">
                <div class="crm-stat-top"><span>فرصت‌های باز</span><span class="crm-stat-icon" aria-hidden="true">↗</span></div>
                <strong>۸</strong>
                <small><span class="crm-trend-up">۳ فرصت</span> در مرحله مذاکره</small>
            </article>
            <article class="crm-stat-card">
                <div class="crm-stat-top"><span>مشتری جدید این ماه</span><span class="crm-stat-icon" aria-hidden="true">＋</span></div>
                <strong>۳</strong>
                <small>در ماه جاری اضافه شده‌اند</small>
            </article>
        </section>

        <section class="crm-dashboard-overview" aria-label="نمای فروش">
            <article class="crm-dashboard-panel crm-pipeline-panel">
                <div class="crm-panel-heading">
                    <div>
                        <p class="crm-eyebrow">فرصت‌های فروش</p>
                        <h2>وضعیت پایپ‌لاین</h2>
                    </div>
                    <span class="crm-panel-total">۸ فرصت</span>
                </div>
                <div class="crm-pipeline-list">
                    <div class="crm-pipeline-row">
                        <div class="crm-pipeline-label"><span>مشتری‌یابی</span><strong>۲</strong></div>
                        <div class="crm-progress-track"><span class="crm-progress-fill crm-progress-teal" style="width: 25%"></span></div>
                    </div>
                    <div class="crm-pipeline-row">
                        <div class="crm-pipeline-label"><span>نیازسنجی</span><strong>۱</strong></div>
                        <div class="crm-progress-track"><span class="crm-progress-fill crm-progress-sage" style="width: 14%"></span></div>
                    </div>
                    <div class="crm-pipeline-row">
                        <div class="crm-pipeline-label"><span>ارائه پیشنهاد</span><strong>۲</strong></div>
                        <div class="crm-progress-track"><span class="crm-progress-fill crm-progress-brown" style="width: 25%"></span></div>
                    </div>
                    <div class="crm-pipeline-row">
                        <div class="crm-pipeline-label"><span>مذاکره</span><strong>۳</strong></div>
                        <div class="crm-progress-track"><span class="crm-progress-fill crm-progress-gold" style="width: 36%"></span></div>
                    </div>
                </div>
                <div class="crm-pipeline-footer"><span>مجموع فرصت‌های فعال</span><strong>۸</strong></div>
            </article>

            <article class="crm-dashboard-panel crm-goal-panel">
                <div class="crm-panel-heading">
                    <div>
                        <p class="crm-eyebrow">هدف ماهانه</p>
                        <h2>پیشرفت فروش</h2>
                    </div>
                    <span class="crm-goal-badge">این ماه</span>
                </div>
                <div class="crm-goal-value"><strong>۶۸٪</strong><span>از هدف محقق شده</span></div>
                <div class="crm-goal-track" role="progressbar" aria-label="پیشرفت هدف فروش ماهانه" aria-valuemin="0" aria-valuemax="100" aria-valuenow="68">
                    <span style="width: 68%"></span>
                </div>
                <div class="crm-goal-meta"><span>فروش ثبت‌شده</span><strong>۶۸۰ میلیون تومان</strong></div>
                <div class="crm-goal-meta"><span>هدف ماه</span><strong>۱ میلیارد تومان</strong></div>
                <div class="crm-goal-note"><span aria-hidden="true">✦</span> برای رسیدن به هدف، ۳۲۰ میلیون تومان باقی مانده است.</div>
            </article>
        </section>

        <section class="crm-dashboard-bottom" aria-label="اقدام‌ها و فعالیت‌ها">
            <article class="crm-dashboard-panel crm-followups-panel">
                <div class="crm-panel-heading">
                    <div>
                        <p class="crm-eyebrow">اولویت‌های کاری</p>
                        <h2>پیگیری‌های نیازمند اقدام</h2>
                    </div>
                    <span class="crm-overdue-count">۲ مورد معوق</span>
                </div>
                <div class="crm-dashboard-table-wrap">
                    <table class="crm-dashboard-table">
                        <thead>
                            <tr><th scope="col">مشتری</th><th scope="col">اقدام بعدی</th><th scope="col">مسئول</th><th scope="col">موعد</th><th scope="col">وضعیت</th></tr>
                        </thead>
                        <tbody>
                            <tr>
                                <th scope="row">خشکبار بهار</th><td>تماس پس از ارسال قیمت پسته</td><td>علی رضایی</td><td>دیروز، ۱۶:۰۰</td><td><span class="crm-status crm-status-overdue">معوق</span></td>
                            </tr>
                            <tr>
                                <th scope="row">فروشگاه نارون</th><td>پیگیری سفارش بادام</td><td>سارا احمدی</td><td>امروز، ۱۰:۳۰</td><td><span class="crm-status crm-status-today">امروز</span></td>
                            </tr>
                            <tr>
                                <th scope="row">پخش سپهر</th><td>ارسال پیش‌فاکتور محصولات</td><td>علی رضایی</td><td>امروز، ۱۴:۰۰</td><td><span class="crm-status crm-status-upcoming">امروز</span></td>
                            </tr>
                            <tr>
                                <th scope="row">بازرگانی آریا</th><td>هماهنگی جلسه معرفی</td><td>مریم کریمی</td><td>فردا، ۱۱:۰۰</td><td><span class="crm-status crm-status-planned">برنامه‌ریزی‌شده</span></td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <a class="crm-panel-action" href="{{ route('crm.customers.index') }}">رفتن به فهرست مشتریان <span aria-hidden="true">←</span></a>
            </article>

            <article class="crm-dashboard-panel crm-activity-panel">
                <div class="crm-panel-heading">
                    <div>
                        <p class="crm-eyebrow">تازه‌ترین رویدادها</p>
                        <h2>فعالیت‌های اخیر</h2>
                    </div>
                    <span class="crm-live-dot" aria-label="به‌روز"></span>
                </div>
                <ol class="crm-activity-list">
                    <li><span class="crm-activity-mark crm-activity-teal" aria-hidden="true">✓</span><div><strong>مرحله فرصت تغییر کرد</strong><p>فروشگاه نارون · ورود به مرحله مذاکره</p><time>۲۰ دقیقه پیش</time></div></li>
                    <li><span class="crm-activity-mark crm-activity-brown" aria-hidden="true">＋</span><div><strong>مشتری جدید ثبت شد</strong><p>پخش سپهر · توسط سارا احمدی</p><time>۱ ساعت پیش</time></div></li>
                    <li><span class="crm-activity-mark crm-activity-gold" aria-hidden="true">◷</span><div><strong>پیگیری برای فردا تنظیم شد</strong><p>بازرگانی آریا · هماهنگی جلسه</p><time>امروز، ۰۹:۱۵</time></div></li>
                    <li><span class="crm-activity-mark crm-activity-sage" aria-hidden="true">↗</span><div><strong>پیشنهاد قیمت ارسال شد</strong><p>خشکبار بهار · محصولات پسته</p><time>امروز، ۰۸:۴۰</time></div></li>
                </ol>
            </article>
        </section>
    </div>
@endsection
