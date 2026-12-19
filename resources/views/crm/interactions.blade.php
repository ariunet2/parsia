@extends('crm.layout')

@section('title', 'تماس‌ها و مکالمات')

@section('content')
    @php
        $formOld = old('_activity_form') === 'interaction';
        $selectedCustomerId = $formOld ? (int) old('customer_id') : $quick['preselect'];
        $filtersActive = $query !== '' || $type !== null || $outcome !== null;
        $nextOpen = $formOld && ($errors->has('next_action') || $errors->has('next_date') || $errors->has('next_time') || old('next_action'));
        $outcomeTone = ['successful' => 'crm-badge-success', 'no_answer' => 'crm-badge-warning', 'needs_follow_up' => 'crm-badge-info', 'other' => ''];
    @endphp

    <div class="crm-page-head">
        <div class="crm-page-title-wrap">
            <h1 class="crm-page-title">تماس‌ها و مکالمات</h1>
            <p class="crm-page-sub">هر تماس یا مکالمه را همین‌جا در چند ثانیه ثبت کنید.</p>
        </div>
    </div>

    <div class="ix-stats">
        <div class="ix-stat"><span class="ix-stat__num">{{ \App\Crm\Activity\ActivityTime::toPersianDigits((string) $stats['today']) }}</span><span class="ix-stat__label">تماس امروز</span></div>
        <div class="ix-stat"><span class="ix-stat__num">{{ \App\Crm\Activity\ActivityTime::toPersianDigits((string) $stats['week']) }}</span><span class="ix-stat__label">۷ روز اخیر</span></div>
        <div class="ix-stat ix-stat--warn"><span class="ix-stat__num">{{ \App\Crm\Activity\ActivityTime::toPersianDigits((string) $stats['no_answer']) }}</span><span class="ix-stat__label">بدون پاسخ (۷ روز)</span></div>
        <div class="ix-stat ix-stat--info"><span class="ix-stat__num">{{ \App\Crm\Activity\ActivityTime::toPersianDigits((string) $stats['needs_follow_up']) }}</span><span class="ix-stat__label">نیازمند پیگیری (۷ روز)</span></div>
    </div>

    <div class="ix-layout">
        @if ($quick['customers']->isNotEmpty())
        <aside class="crm-card ix-quick" id="ix-form" aria-labelledby="ix-quick-title">
            <div class="crm-card-head"><h2 class="crm-card-title" id="ix-quick-title">ثبت سریع تماس</h2><span class="crm-page-sub">Ctrl + Enter برای ثبت</span></div>
            <div class="crm-card-body">
                @if ($formOld && $errors->any())
                    <div class="crm-flash is-error ix-errors" role="alert">
                        <div><strong>لطفاً موارد زیر را بررسی کنید:</strong>
                            <ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
                        </div>
                    </div>
                @endif
                <form method="POST" action="{{ $selectedCustomerId ? route('crm.customers.interactions.store', $selectedCustomerId) : '#' }}" id="ix-form-el" data-store-url="{{ route('crm.customers.interactions.store', '__ID__') }}" data-presets='@json($quick['presets'])' class="crm-form-stack">
                    @csrf
                    <input type="hidden" name="_activity_form" value="interaction">
                    <input type="hidden" name="_return" value="interactions">
                    <input type="hidden" name="customer_id" id="ix-customer-id" value="{{ $selectedCustomerId ?: '' }}">

                    <div class="ix-sec">
                    <h3 class="ix-sec__title"><span>۱</span> مشتری</h3>
                    <div class="crm-field">
                        <label class="crm-label" for="ix-customer-search">مشتری <span class="crm-req">*</span></label>
                        <input class="crm-input" id="ix-customer-search" list="ix-customers" placeholder="نام یا شمارهٔ مشتری را تایپ کنید…" autocomplete="off" required
                               value="{{ optional($quick['customers']->firstWhere('id', $selectedCustomerId))->display_name }}">
                        <datalist id="ix-customers">
                            @foreach ($quick['customers'] as $c)
                                <option value="{{ $c->display_name }}{{ $c->mobile ? ' — '.$c->mobile : '' }}" data-id="{{ $c->id }}"></option>
                            @endforeach
                        </datalist>
                        <p class="crm-field-hint" id="ix-customer-hint" hidden>مشتری را از فهرست پیشنهادی انتخاب کنید.</p>
                    </div>
                    </div>

                    <div class="ix-sec">
                    <h3 class="ix-sec__title"><span>۲</span> جزئیات تماس</h3>

                    <div class="crm-field">
                        <span class="crm-label">نوع ارتباط</span>
                        <div class="ix-seg" role="radiogroup" aria-label="نوع ارتباط">
                            @foreach (\App\Crm\Activity\ActivityLabels::TYPES as $value => $label)
                                <label><input type="radio" name="type" value="{{ $value }}" @checked(old('type', 'phone') === $value) required><span>{{ $label }}</span></label>
                            @endforeach
                        </div>
                    </div>

                    <div class="crm-field">
                        <span class="crm-label">نتیجه</span>
                        <div class="ix-seg ix-seg--outcome" role="radiogroup" aria-label="نتیجه">
                            @foreach (\App\Crm\Activity\ActivityLabels::OUTCOMES as $value => $label)
                                <label data-outcome="{{ $value }}"><input type="radio" name="outcome" value="{{ $value }}" @checked(old('outcome', 'successful') === $value) required><span>{{ $label }}</span></label>
                            @endforeach
                        </div>
                    </div>

                    <div class="ix-row">
                        <x-jalali-picker name="date" label="تاریخ" :required="true" :defaultToday="true" id="ix-date" />
                        <div class="crm-field">
                            <label class="crm-label" for="ix-time">ساعت <span class="crm-req">*</span></label>
                            <input class="crm-input" id="ix-time" name="time" type="text" dir="ltr" inputmode="numeric" maxlength="5" placeholder="14:30" autocomplete="off" required value="{{ old('time', $quick['nowTime']) }}">
                        </div>
                    </div>

                    </div>

                    <div class="ix-sec">
                    <h3 class="ix-sec__title"><span>۳</span> شرح</h3>
                    <div class="crm-field">
                        <label class="crm-label" for="ix-subject">موضوع <span class="crm-page-sub">(اختیاری)</span></label>
                        <input class="crm-input" id="ix-subject" name="subject" maxlength="255" value="{{ $formOld ? old('subject') : '' }}" placeholder="مثلاً پیگیری سفارش">
                        <div class="ix-chips" data-fill="#ix-subject">
                            @foreach (['پیگیری سفارش', 'پیگیری پرداخت', 'معرفی محصول', 'پشتیبانی', 'استعلام قیمت'] as $chip)
                                <button type="button" class="ix-chip" data-value="{{ $chip }}">{{ $chip }}</button>
                            @endforeach
                        </div>
                    </div>

                    <div class="crm-field">
                        <label class="crm-label" for="ix-notes">شرح مکالمه</label>
                        <textarea class="crm-textarea" id="ix-notes" name="notes" rows="3" maxlength="5000" placeholder="خلاصهٔ آنچه گفته شد…">{{ $formOld ? old('notes') : '' }}</textarea>
                    </div>
                    </div>

                    <details class="ix-next" @if ($nextOpen) open @endif>
                        <summary><span>۴</span> اقدام بعدی / پیگیری <em>(اختیاری)</em></summary>
                        <div class="crm-form-stack ix-next__body">
                            <div class="crm-field">
                                <label class="crm-label" for="ix-next-action">چه کاری باید انجام شود؟</label>
                                <input class="crm-input" id="ix-next-action" name="next_action" maxlength="200" value="{{ $formOld ? old('next_action') : '' }}" placeholder="مثلاً ارسال پیش‌فاکتور">
                            </div>
                            <div class="ix-chips" aria-label="زمان‌بندی سریع">
                                <button type="button" class="ix-chip" data-preset="tomorrow">فردا</button>
                                <button type="button" class="ix-chip" data-preset="three_days">۳ روز دیگر</button>
                                <button type="button" class="ix-chip" data-preset="next_week">هفتهٔ بعد</button>
                            </div>
                            <div class="ix-row">
                                <x-jalali-picker name="next_date" label="تاریخ پیگیری" id="ix-next-date" />
                                <div class="crm-field">
                                    <label class="crm-label" for="ix-next-time">ساعت</label>
                                    <input class="crm-input" id="ix-next-time" name="next_time" type="text" dir="ltr" inputmode="numeric" maxlength="5" placeholder="10:00" autocomplete="off" value="{{ $formOld ? old('next_time') : '' }}">
                                </div>
                            </div>
                            <div class="ix-row">
                                <div class="crm-field">
                                    <label class="crm-label" for="ix-next-kind">نوع</label>
                                    <select class="crm-select" id="ix-next-kind" name="next_kind">
                                        @foreach (\App\Crm\Activity\ActivityLabels::FOLLOW_UP_KINDS as $value => $label)
                                            <option value="{{ $value }}" @selected(old('next_kind', 'phone') === $value)>{{ $label }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="crm-field">
                                    <label class="crm-label" for="ix-priority">اولویت</label>
                                    <select class="crm-select" id="ix-priority" name="priority">
                                        @foreach (\App\Crm\Activity\ActivityLabels::PRIORITIES as $value => $label)
                                            <option value="{{ $value }}" @selected(old('priority', 'normal') === $value)>{{ $label }}</option>
                                        @endforeach
                                    </select>
                                </div>
                            </div>
                        </div>
                    </details>

                    <div class="crm-actions ix-actions">
                        <button type="submit" class="crm-btn crm-btn-primary">ثبت تماس</button>
                    </div>
                </form>
            </div>
        </aside>
        @endif

        <section class="crm-card ix-list" aria-label="فهرست تعامل‌ها">
            <div class="crm-card-head">
                <h2 class="crm-card-title">سوابق ثبت‌شده</h2>
                @if ($filtersActive)<span class="crm-page-sub">نتیجهٔ فیلتر‌شده</span>@endif
            </div>
            <form method="GET" action="{{ route('crm.interactions.index') }}" class="ix-toolbar" id="ix-filters" role="search">
                <div class="ix-tool ix-tool--search">
                    <label class="crm-label" for="ix-q">جست‌وجو</label>
                    <div class="ix-search">
                        <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
                        <input class="crm-input" id="ix-q" name="q" type="search" value="{{ $query }}" placeholder="نام مشتری یا موضوع…">
                    </div>
                </div>
                <div class="ix-tool">
                    <label class="crm-label" for="ix-f-type">نوع ارتباط</label>
                    <select class="crm-select" id="ix-f-type" name="type">
                        <option value="">همه</option>
                        @foreach (\App\Crm\Activity\ActivityLabels::TYPES as $value => $label)
                            <option value="{{ $value }}" @selected($type === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="ix-tool">
                    <label class="crm-label" for="ix-f-outcome">نتیجه</label>
                    <select class="crm-select" id="ix-f-outcome" name="outcome">
                        <option value="">همه</option>
                        @foreach (\App\Crm\Activity\ActivityLabels::OUTCOMES as $value => $label)
                            <option value="{{ $value }}" @selected($outcome === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="ix-tool ix-tool--btn">
                    <button type="submit" class="crm-btn crm-btn-primary crm-btn-sm">جست‌وجو</button>
                </div>
            </form>
            @if ($filtersActive)
                @php
                    $base = array_filter(['q' => $query, 'type' => $type, 'outcome' => $outcome], fn ($v) => $v !== null && $v !== '');
                @endphp
                <div class="ix-active" aria-label="فیلترهای فعال">
                    <span class="ix-active__title">فیلترهای فعال:</span>
                    @if ($query !== '')<a class="ix-tag" href="{{ route('crm.interactions.index', array_diff_key($base, ['q' => 1])) }}">«{{ $query }}» <b aria-hidden="true">×</b><span class="sr-only">حذف</span></a>@endif
                    @if ($type !== null)<a class="ix-tag" href="{{ route('crm.interactions.index', array_diff_key($base, ['type' => 1])) }}">{{ \App\Crm\Activity\ActivityLabels::TYPES[$type] }} <b aria-hidden="true">×</b><span class="sr-only">حذف</span></a>@endif
                    @if ($outcome !== null)<a class="ix-tag" href="{{ route('crm.interactions.index', array_diff_key($base, ['outcome' => 1])) }}">{{ \App\Crm\Activity\ActivityLabels::OUTCOMES[$outcome] }} <b aria-hidden="true">×</b><span class="sr-only">حذف</span></a>@endif
                    <a class="ix-clear" href="{{ route('crm.interactions.index') }}">پاک کردن همه</a>
                </div>
            @endif
            @include('crm.activity.interaction-table')
            @include('crm.activity.interaction-pager')
        </section>
    </div>
@endsection
