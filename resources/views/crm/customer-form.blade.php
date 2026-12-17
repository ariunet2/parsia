@extends('crm.layout')

@php
    $editing = $customer->exists;
    $formTitle = $editing ? 'ویرایش مشتری' : 'ثبت مشتری جدید';
    $customerProfile = $customer->profile ?? [];
    $profileValue = fn (string $key, mixed $fallback = null) => old('profile.' . $key, data_get($customerProfile, $key, $fallback));
    $optionLabels = ['business_type' => 'نوع کسب‌وکار', 'customer_group' => 'گروه مشتری', 'relationship_status' => 'وضعیت ارتباط'];
@endphp

@section('title', $formTitle)

@section('content')
    <div class="page-heading">
        <div>
            <a href="{{ $editing ? route('crm.customers.show', $customer) : route('crm.customers.index') }}">{{ $editing ? 'بازگشت به پرونده' : 'بازگشت به مشتریان' }}</a>
            <h1>{{ $formTitle }}</h1>
            <p class="muted">اطلاعات پایه را وارد کنید. موارد ستاره‌دار الزامی هستند.</p>
        </div>
    </div>

    @if ($errors->any())
        <div class="errors" role="alert" aria-labelledby="customer-form-errors-title">
            <strong id="customer-form-errors-title">ذخیره انجام نشد. موارد زیر را بررسی کنید:</strong>
            <ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
        </div>
    @endif

    <form class="panel" method="POST" action="{{ $editing ? route('crm.customers.update', $customer) : route('crm.customers.store') }}">
        @csrf
        @if ($editing) @method('PATCH') @endif

        <fieldset class="fieldset">
            <legend>اطلاعات اصلی</legend>
            <div class="form-grid">
                @if ($sourceManaged)
                    <div class="field field--full">
                        <span class="field-label">نام مشتری</span>
                        <p class="source-value">{{ $customer->display_name }}</p>
                        <span class="hint">این نام از منبع ثبت مشتری دریافت می‌شود.</span>
                    </div>
                @else
                    <div class="field">
                        <label for="customer-first-name">نام <span class="muted">(اختیاری)</span></label>
                        <input id="customer-first-name" name="first_name" value="{{ old('first_name', $customer->first_name) }}" autocomplete="given-name" @if ($errors->has('first_name')) aria-invalid="true" aria-describedby="customer-first-name-error" @endif>
                        @if ($errors->has('first_name'))<span id="customer-first-name-error" class="danger-text">{{ $errors->first('first_name') }}</span>@endif
                    </div>
                    <div class="field">
                        <label for="customer-last-name">نام خانوادگی <span class="muted">(اختیاری)</span></label>
                        <input id="customer-last-name" name="last_name" value="{{ old('last_name', $customer->last_name) }}" autocomplete="family-name" @if ($errors->has('last_name')) aria-invalid="true" aria-describedby="customer-last-name-error" @endif>
                        @if ($errors->has('last_name'))<span id="customer-last-name-error" class="danger-text">{{ $errors->first('last_name') }}</span>@endif
                    </div>
                    <div class="field field--full">
                        <label for="customer-company-name">نام شرکت <span class="muted">(اختیاری)</span></label>
                        <input id="customer-company-name" name="company_name" value="{{ old('company_name', $customer->company_name) }}" autocomplete="organization" @if ($errors->has('company_name')) aria-invalid="true" aria-describedby="customer-company-name-error" @endif>
                        @if ($errors->has('company_name'))<span id="customer-company-name-error" class="danger-text">{{ $errors->first('company_name') }}</span>@endif
                    </div>
                @endif

                @if ($canContact)
                    <div class="field">
                        <label for="customer-mobile">تلفن همراه <span class="muted">(اختیاری)</span></label>
                        <input id="customer-mobile" name="mobile" type="tel" inputmode="tel" dir="ltr" autocomplete="tel" value="{{ old('mobile', $customer->mobile) }}" @if ($sourceMobileLocked) readonly @endif @if ($errors->has('mobile')) aria-invalid="true" @endif @if ($sourceMobileLocked || $errors->has('mobile')) aria-describedby="{{ implode(' ', array_filter([$sourceMobileLocked ? 'customer-mobile-hint' : null, $errors->has('mobile') ? 'customer-mobile-error' : null])) }}" @endif>
                        @if ($sourceMobileLocked)<span id="customer-mobile-hint" class="hint">این شماره از منبع ثبت مشتری دریافت شده و قابل تغییر نیست.</span>@endif
                        @if ($errors->has('mobile'))<span id="customer-mobile-error" class="danger-text">{{ $errors->first('mobile') }}</span>@endif
                    </div>
                    <div class="field">
                        <label for="customer-province">استان <span class="muted">(اختیاری)</span></label>
                        <select id="customer-province" name="province" @if ($errors->has('province')) aria-invalid="true" aria-describedby="customer-province-error" @endif>
                            <option value="">انتخاب استان</option>
                            @if ($customer->province && !in_array($customer->province, $provinces, true))
                                <option value="{{ $customer->province }}" @selected(old('province', $customer->province) === $customer->province)>{{ $customer->province }} (ثبت‌شده)</option>
                            @endif
                            @foreach ($provinces as $province)
                                <option value="{{ $province }}" @selected(old('province', $customer->province) === $province)>{{ $province }}</option>
                            @endforeach
                        </select>
                        @if ($errors->has('province'))<span id="customer-province-error" class="danger-text">{{ $errors->first('province') }}</span>@endif
                    </div>
                    <div class="field">
                        <label for="customer-city">شهر <span class="muted">(اختیاری)</span></label>
                        <input id="customer-city" name="city" value="{{ old('city', $customer->city) }}" autocomplete="address-level2" @if ($sourceManaged) readonly @endif @if ($errors->has('city')) aria-invalid="true" @endif @if ($sourceManaged || $errors->has('city')) aria-describedby="{{ implode(' ', array_filter([$sourceManaged ? 'customer-city-hint' : null, $errors->has('city') ? 'customer-city-error' : null])) }}" @endif>
                        @if ($sourceManaged)<span id="customer-city-hint" class="hint">شهر از منبع ثبت مشتری دریافت می‌شود.</span>@endif
                        @if ($errors->has('city'))<span id="customer-city-error" class="danger-text">{{ $errors->first('city') }}</span>@endif
                    </div>
                    <div class="field">
                        <label for="customer-region">منطقه <span class="muted">(اختیاری)</span></label>
                        <input id="customer-region" name="region" value="{{ old('region', $customer->region) }}" @if ($errors->has('region')) aria-invalid="true" aria-describedby="customer-region-error" @endif>
                        @if ($errors->has('region'))<span id="customer-region-error" class="danger-text">{{ $errors->first('region') }}</span>@endif
                    </div>
                    <div class="field field--full">
                        <label for="customer-address">نشانی <span class="muted">(اختیاری)</span></label>
                        <textarea id="customer-address" name="address" autocomplete="street-address" @if ($errors->has('address')) aria-invalid="true" aria-describedby="customer-address-error" @endif>{{ old('address', $customer->address) }}</textarea>
                        @if ($errors->has('address'))<span id="customer-address-error" class="danger-text">{{ $errors->first('address') }}</span>@endif
                    </div>
                @endif
                @if ($assignees !== null)
                    <div class="field field--full">
                        <label for="customer-assignee">کارشناس مسئول</label>
                        <select id="customer-assignee" name="assigned_user_id" @if ($errors->has('assigned_user_id')) aria-invalid="true" aria-describedby="customer-assignee-error" @endif>
                            <option value="">بدون کارشناس مسئول</option>
                            @foreach ($assignees as $assignee)
                                <option value="{{ $assignee->id }}" @selected((string) old('assigned_user_id', $customer->assigned_user_id) === (string) $assignee->id)>{{ $assignee->name }}</option>
                            @endforeach
                        </select>
                        @if ($errors->has('assigned_user_id'))<span id="customer-assignee-error" class="danger-text">{{ $errors->first('assigned_user_id') }}</span>@endif
                    </div>
                @endif
            </div>
        </fieldset>

        <fieldset class="fieldset customer-profile-fields">
            <legend>دسته‌بندی و اطلاعات تکمیلی</legend>
            <div class="form-grid">
                @foreach ($optionLabels as $kind => $label)
                    @php $selectedId = (string) $profileValue($kind, ''); @endphp
                    <div class="field">
                        <label for="customer-{{ $kind }}">{{ $label }}</label>
                        <select id="customer-{{ $kind }}" name="profile[{{ $kind }}]" @if ($errors->has('profile.' . $kind)) aria-invalid="true" aria-describedby="customer-{{ $kind }}-error" @endif>
                            <option value="">بدون انتخاب</option>
                            @foreach ($options[$kind] ?? [] as $option)
                                <option value="{{ $option->id }}" @selected($selectedId === (string) $option->id)>
                                    {{ $option->name }}@if (!$option->is_active) (غیرفعال؛ انتخاب ثبت‌شده)@endif
                                </option>
                            @endforeach
                        </select>
                        @if ($errors->has('profile.' . $kind))<span id="customer-{{ $kind }}-error" class="danger-text">{{ $errors->first('profile.' . $kind) }}</span>@endif
                    </div>
                @endforeach

                <div class="field field--full">
                    <span class="field-label">برچسب‌ها</span>
                    @php $selectedTags = collect($profileValue('tags', []))->map(fn ($id) => (string) $id)->all(); @endphp
                    <div class="choice-row">
                        @forelse ($options['tag'] ?? [] as $tag)
                            <label class="choice" for="customer-tag-{{ $tag->id }}">
                                <input id="customer-tag-{{ $tag->id }}" type="checkbox" name="profile[tags][]" value="{{ $tag->id }}" @checked(in_array((string) $tag->id, $selectedTags, true))>
                                {{ $tag->name }}@if (!$tag->is_active) <span class="muted">(غیرفعال)</span>@endif
                            </label>
                        @empty
                            <span class="muted">برچسبی برای انتخاب وجود ندارد.</span>
                        @endforelse
                    </div>
                    @if ($errors->has('profile.tags') || $errors->has('profile.tags.*'))<span class="danger-text">{{ $errors->first('profile.tags') ?: $errors->first('profile.tags.*') }}</span>@endif
                </div>

                @foreach ($options['field'] ?? [] as $fieldOption)
                    @php
                        $fieldKey = (string) $fieldOption->id;
                        $fieldName = 'profile.fields.' . $fieldKey;
                        $fieldValue = old($fieldName, data_get($customerProfile, 'fields.' . $fieldKey, ''));
                        $fieldError = $errors->has($fieldName);
                    @endphp
                    <div class="field">
                        <label for="customer-field-{{ $fieldKey }}">{{ $fieldOption->name }}@if ($fieldOption->is_required) <span aria-hidden="true">*</span>@else <span class="muted">(اختیاری)</span>@endif @if (!$fieldOption->is_active)<span class="muted">(غیرفعال؛ مقدار ثبت‌شده)</span>@endif</label>
                        @if ($fieldOption->field_type === 'select')
                            <select id="customer-field-{{ $fieldKey }}" name="profile[fields][{{ $fieldKey }}]" @disabled(!$fieldOption->is_active) @if ($fieldError) aria-invalid="true" aria-describedby="customer-field-{{ $fieldKey }}-error" @endif @required($fieldOption->is_active && $fieldOption->is_required)>
                                <option value="">انتخاب کنید</option>
                                @foreach ($fieldOption->choices ?? [] as $choice)
                                    <option value="{{ $choice }}" @selected((string) $fieldValue === (string) $choice)>{{ $choice }}</option>
                                @endforeach
                                @if (!$fieldOption->is_active && $fieldValue !== '' && !in_array($fieldValue, $fieldOption->choices ?? [], true))
                                    <option value="{{ $fieldValue }}" selected>{{ $fieldValue }} (مقدار ثبت‌شده)</option>
                                @endif
                            </select>
                        @elseif ($fieldOption->field_type === 'date')
                            <input id="customer-field-{{ $fieldKey }}" name="profile[fields][{{ $fieldKey }}]" type="text" class="crm-input crm-jalali-input" dir="ltr" placeholder="۱۴۰۳/۰۹/۲۵" data-jalali-display value="{{ $fieldValue }}" @disabled(!$fieldOption->is_active) @required($fieldOption->is_active && $fieldOption->is_required) @if ($fieldError) aria-invalid="true" aria-describedby="customer-field-{{ $fieldKey }}-error" @endif>
                        @else
                            <input class="crm-input" id="customer-field-{{ $fieldKey }}" name="profile[fields][{{ $fieldKey }}]" type="{{ $fieldOption->field_type === 'number' ? 'number' : 'text' }}" value="{{ $fieldValue }}" @disabled(!$fieldOption->is_active) @required($fieldOption->is_active && $fieldOption->is_required) @if ($fieldError) aria-invalid="true" aria-describedby="customer-field-{{ $fieldKey }}-error" @endif>
                        @endif
                        @if ($fieldError)<span id="customer-field-{{ $fieldKey }}-error" class="danger-text">{{ $errors->first($fieldName) }}</span>@endif
                    </div>
                @endforeach
            </div>
        </fieldset>

        <div class="form-actions">
            <button type="submit">{{ $editing ? 'ذخیرهٔ تغییرات' : 'ثبت مشتری' }}</button>
            <a class="button-link button-link--secondary" href="{{ $editing ? route('crm.customers.show', $customer) : route('crm.customers.index') }}">انصراف</a>
        </div>
    </form>
@endsection
