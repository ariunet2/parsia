@php
    $isCreate = ($mode ?? 'create') === 'create';
    $productValues = old('products', $opportunity?->products ?? ['']);
    $selectedPipelineId = old('pipeline_id', $opportunity?->stage?->sales_pipeline_id ?? $pipeline?->id ?? null);
    $selectedStageId = old('sales_stage_id', $opportunity?->sales_stage_id ?? $stages->first()?->id ?? null);
@endphp
<form class="sales-form" method="POST" action="{{ $isCreate ? route('crm.opportunities.store') : route('crm.opportunities.update', $opportunity) }}">
    @csrf
    @unless ($isCreate) @method('PATCH') @endunless
    @if ($isCreate)
        <input type="hidden" name="status" value="open">
    @endif
    @if ($errors->any())
        <div class="errors" role="alert">
            <p>لطفاً موارد زیر را بررسی کنید:</p>
            <ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
        </div>
    @endif
    <div class="form-grid">
        <section class="form-section"><h3 class="form-section__title">اطلاعات اصلی</h3><div class="form-section__body">
        <div class="field">
            <label for="opportunity-customer">مشتری</label>
            <select id="opportunity-customer" name="customer_id" required @if ($customers->isEmpty()) disabled @endif>
                <option value="">انتخاب مشتری</option>
                @foreach ($customers as $customer)
                    <option value="{{ $customer->id }}" @selected((string) old('customer_id', $opportunity?->customer_id ?? $customerId ?? '') === (string) $customer->id)>{{ $customer->display_name }}</option>
                @endforeach
            </select>
            @if ($customers->isEmpty())<span class="hint">مشتری در دسترس برای ثبت فرصت وجود ندارد.</span>@endif
            @error('customer_id')<span class="field-error">{{ $message }}</span>@enderror
        </div>
        <div class="field">
            <label for="opportunity-pipeline">پایپ‌لاین</label>
            <select id="opportunity-pipeline" name="pipeline_id" required>
                @foreach (($pipelines ?? collect()) as $availablePipeline)
                    <option value="{{ $availablePipeline->id }}" data-stages="{{ $availablePipeline->stages->map(fn ($stage) => ['id' => $stage->id, 'name' => $stage->name])->toJson() }}" @selected((string) $selectedPipelineId === (string) $availablePipeline->id)>{{ $availablePipeline->name }}</option>
                @endforeach
            </select>
            @error('pipeline_id')<span class="field-error">{{ $message }}</span>@enderror
        </div>
        <div class="field">
            <label for="opportunity-stage">مرحله</label>
            <select id="opportunity-stage" name="sales_stage_id" required>
                @foreach ($stages as $stage)
                    <option value="{{ $stage->id }}" @selected((string) $selectedStageId === (string) $stage->id)>{{ $stage->name }}</option>
                @endforeach
            </select>
            @error('sales_stage_id')<span class="field-error">{{ $message }}</span>@enderror
        </div>
        @if ($isCreate || ($canAssign ?? true))
            <div class="field">
                <label for="opportunity-assignee">کارشناس مسئول</label>
                <select id="opportunity-assignee" name="assigned_to">
                    <option value="">کارشناس فعلی</option>
                    @foreach ($assignees as $assignee)
                        <option value="{{ $assignee->id }}" @selected((string) old('assigned_to', $opportunity?->assigned_to ?? auth()->id()) === (string) $assignee->id)>{{ $assignee->name }}</option>
                    @endforeach
                </select>
                @error('assigned_to')<span class="field-error">{{ $message }}</span>@enderror
            </div>
        @endif
        </div></section>
        <section class="form-section"><h3 class="form-section__title">ارزش و پیگیری</h3><div class="form-section__body">
        <div class="field">
            @php($organization = app(\App\Crm\Administration\OrganizationSettings::class))
            @php($currency = old('value_currency', $organization->get()['currency']))
            <input type="hidden" name="value_currency" value="{{ $currency }}">
            <label for="opportunity-value">ارزش احتمالی ({{ $currency === 'rial' ? 'ریال' : 'تومان' }})</label>
            <div class="input-unit"><input id="opportunity-value" name="value" type="number" min="0" step="0.01" inputmode="decimal" value="{{ old('value', $organization->displayAmount($opportunity?->value)) }}" required><span class="input-unit__suffix" aria-hidden="true">{{ $currency === 'rial' ? 'ریال' : 'تومان' }}</span></div>
            @error('value')<span class="field-error">{{ $message }}</span>@enderror
        </div>
        <div class="field">
            <label for="opportunity-probability">احتمال موفقیت (درصد)</label>
            <div class="input-unit"><input id="opportunity-probability" name="probability" type="number" min="0" max="100" step="1" inputmode="numeric" value="{{ old('probability', $opportunity?->probability ?? 25) }}" required><span class="input-unit__suffix" aria-hidden="true">٪</span></div>
            @error('probability')<span class="field-error">{{ $message }}</span>@enderror
        </div>
        <div class="field">
            <label for="opportunity-follow-up">موعد پیگیری</label>
            <input id="opportunity-follow-up" name="follow_up_at" type="text" dir="ltr" maxlength="16" placeholder="۱۴۰۵/۰۹/۲۴ ۱۴:۳۰" aria-describedby="opportunity-follow-up-hint" value="{{ old('follow_up_at', $opportunity?->follow_up_at ? \App\Crm\Activity\ActivityTime::format($opportunity->follow_up_at) : '') }}">
            <span class="hint" id="opportunity-follow-up-hint">تاریخ شمسی و ساعت ۲۴ ساعته به وقت تهران.</span>
            @error('follow_up_at')<span class="field-error">{{ $message }}</span>@enderror
        </div>
        </div></section>
        <section class="form-section"><h3 class="form-section__title">محصولات مورد تقاضا</h3><div class="form-section__body form-section__body--one">
        <fieldset class="fieldset field--full">
            <legend>محصولات مورد تقاضا</legend>
            <div class="product-fields" data-product-fields>
                @foreach ($productValues as $product)
                    <div class="product-row">
                        <label class="sr-only" for="opportunity-product-{{ $loop->index }}">نام محصول {{ $loop->iteration }}</label>
                        <input id="opportunity-product-{{ $loop->index }}" name="products[]" maxlength="160" value="{{ $product }}" @if ($loop->first) required @endif placeholder="نام محصول">
                        @if (! $loop->first)<button class="button--quiet" type="button" data-remove-product aria-label="حذف محصول {{ $loop->iteration }}">حذف</button>@endif
                    </div>
                @endforeach
            </div>
            <button class="button--secondary" type="button" data-add-product>+ افزودن محصول</button>
            @error('products')<span class="field-error">{{ $message }}</span>@enderror
        </fieldset>
        </div></section>
        @unless ($isCreate)
        <section class="form-section"><h3 class="form-section__title">وضعیت و نتیجه</h3><div class="form-section__body">
            <div class="field">
                <label for="opportunity-status">وضعیت</label>
                <select id="opportunity-status" name="status" data-opportunity-status>
                    <option value="open" @selected(old('status', $opportunity->status) === 'open')>باز</option>
                    <option value="won" @selected(old('status', $opportunity->status) === 'won')>موفق</option>
                    <option value="lost" @selected(old('status', $opportunity->status) === 'lost')>ناموفق</option>
                </select>
                @error('status')<span class="field-error">{{ $message }}</span>@enderror
            </div>
            <div class="field" data-closure-field="won">
                <label for="opportunity-result">نتیجهٔ فروش <span class="muted">(برای موفق شدن لازم است؛ برای ناموفق اختیاری)</span></label>
                <textarea id="opportunity-result" name="result" maxlength="2000">{{ old('result', $opportunity->result) }}</textarea>
                @error('result')<span class="field-error">{{ $message }}</span>@enderror
            </div>
            <div class="field" data-closure-field="lost">
                <label for="opportunity-loss-reason">علت ناموفق شدن <span class="muted">(برای بستن ناموفق لازم است)</span></label>
                <textarea id="opportunity-loss-reason" name="loss_reason" maxlength="2000">{{ old('loss_reason', $opportunity->loss_reason) }}</textarea>
                @error('loss_reason')<span class="field-error">{{ $message }}</span>@enderror
            </div>
        </div></section>
        @endunless
        <section class="form-section"><h3 class="form-section__title">توضیحات مذاکره</h3><div class="form-section__body form-section__body--one">
        <div class="field field--full">
            <label for="opportunity-notes">توضیحات مذاکره</label>
            <textarea id="opportunity-notes" name="notes" maxlength="5000">{{ old('notes', $opportunity?->notes) }}</textarea>
            @error('notes')<span class="field-error">{{ $message }}</span>@enderror
        </div>
        </div></section>
    </div>
    <div class="form-actions">
        <button type="submit" @if ($customers->isEmpty()) disabled @endif>{{ $isCreate ? 'ثبت فرصت' : 'ذخیرهٔ تغییرات' }}</button>
        @unless ($isCreate)<a class="button-link button-link--secondary" href="{{ route('crm.opportunities.show', $opportunity) }}">لغو</a>@endunless
    </div>
</form>
