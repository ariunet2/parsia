@extends('crm.layout')

@php
    $kindLabels = ['business_type' => 'نوع کسب‌وکار', 'customer_group' => 'گروه مشتری', 'relationship_status' => 'وضعیت ارتباط', 'tag' => 'برچسب', 'field' => 'فیلد سفارشی'];
    $fieldTypes = ['text' => 'متن', 'number' => 'عدد', 'date' => 'تاریخ', 'select' => 'فهرست انتخابی'];
@endphp

@section('title', 'مدیریت دسته‌بندی مشتریان')

@section('content')
    <div class="page-heading">
        <div>
            <a href="{{ route('crm.customers.index') }}">بازگشت به مشتریان</a>
            <h1>مدیریت دسته‌بندی مشتریان</h1>
            <p class="muted">گزینه‌های پروندهٔ مشتری، برچسب‌ها و فیلدهای سفارشی را مدیریت کنید.</p>
        </div>
    </div>

    @if ($errors->any())
        <div class="errors" role="alert" aria-labelledby="catalog-errors-title">
            <strong id="catalog-errors-title">ذخیره انجام نشد. موارد زیر را بررسی کنید:</strong>
            <ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
        </div>
    @endif

    <section class="panel" aria-labelledby="catalog-create-title">
        <h2 id="catalog-create-title">افزودن گزینه</h2>
        <form method="POST" action="{{ route('crm.customers.catalog.store') }}">
            @csrf
            <div class="form-grid">
                <div class="field">
                    <label for="catalog-new-name">نام</label>
                    <input id="catalog-new-name" name="name" value="{{ old('name') }}" required @if ($errors->has('name')) aria-invalid="true" aria-describedby="catalog-name-error" @endif>
                    @if ($errors->has('name'))<span id="catalog-name-error" class="danger-text">{{ $errors->first('name') }}</span>@endif
                </div>
                <div class="field">
                    <label for="catalog-new-kind">نوع</label>
                    <select id="catalog-new-kind" name="kind" required @if ($errors->has('kind')) aria-invalid="true" aria-describedby="catalog-kind-error" @endif>
                        <option value="">انتخاب نوع</option>
                        @foreach ($kindLabels as $kind => $label)
                            <option value="{{ $kind }}" @selected(old('kind') === $kind)>{{ $label }}</option>
                        @endforeach
                    </select>
                    @if ($errors->has('kind'))<span id="catalog-kind-error" class="danger-text">{{ $errors->first('kind') }}</span>@endif
                </div>
                <div class="field">
                    <label for="catalog-new-field-type">نوع فیلد</label>
                    <select id="catalog-new-field-type" name="field_type" aria-describedby="catalog-field-type-hint{{ $errors->has('field_type') ? ' catalog-field-type-error' : '' }}" @if ($errors->has('field_type')) aria-invalid="true" @endif>
                        <option value="">فقط برای فیلد سفارشی</option>
                        @foreach ($fieldTypes as $type => $label)
                            <option value="{{ $type }}" @selected(old('field_type') === $type)>{{ $label }}</option>
                        @endforeach
                    </select>
                    <span id="catalog-field-type-hint" class="hint">برای نوع‌های دیگر خالی بگذارید.</span>
                    @if ($errors->has('field_type'))<span id="catalog-field-type-error" class="danger-text">{{ $errors->first('field_type') }}</span>@endif
                </div>
                <div class="field field--full">
                    <label for="catalog-new-choices">گزینه‌های فهرست انتخابی <span class="muted">(هر گزینه در یک خط؛ فقط برای فیلد انتخابی)</span></label>
                    <textarea id="catalog-new-choices" name="choices" @if ($errors->has('choices')) aria-invalid="true" aria-describedby="catalog-choices-error" @endif>{{ old('choices') }}</textarea>
                    @if ($errors->has('choices'))<span id="catalog-choices-error" class="danger-text">{{ $errors->first('choices') }}</span>@endif
                </div>
                <label class="choice field--full" for="catalog-new-required"><input id="catalog-new-required" type="checkbox" name="is_required" value="1" @checked(old('is_required'))> فیلد برای مشتریان الزامی باشد</label>
            </div>
            <div class="form-actions"><button type="submit">افزودن به فهرست</button></div>
        </form>
    </section>

    @foreach ($kindLabels as $kind => $label)
        @php $groupOptions = $options[$kind] ?? collect(); @endphp
        <section class="panel" aria-labelledby="catalog-{{ $kind }}-title">
            <div class="page-heading">
                <div>
                    <h2 id="catalog-{{ $kind }}-title">{{ $label }}</h2>
                    <p class="muted">{{ $groupOptions->count() }} گزینه</p>
                </div>
            </div>
            @forelse ($groupOptions as $option)
                <details class="catalog-option">
                    <summary>
                        <strong>{{ $option->name }}</strong>
                        <span class="badge {{ $option->is_active ? '' : 'badge--inactive' }}">{{ $option->is_active ? 'فعال' : 'غیرفعال' }}</span>
                    </summary>
                    <form class="catalog-option__form" method="POST" action="{{ route('crm.customers.catalog.update', $option) }}">
                        @csrf
                        @method('PATCH')
                        <div class="form-grid">
                            <div class="field">
                                <label for="catalog-option-{{ $option->id }}-name">نام</label>
                                <input id="catalog-option-{{ $option->id }}-name" name="name" value="{{ old('name', $option->name) }}" required>
                            </div>
                            <div class="field">
                                <span class="field-label">نوع</span>
                                <p class="source-value">{{ $kindLabels[$option->kind] ?? $option->kind }}</p>
                            </div>
                            @if ($option->kind === 'field')
                                <div class="field">
                                    <span class="field-label">نوع فیلد</span>
                                    <p class="source-value">{{ $fieldTypes[$option->field_type] ?? $option->field_type }}</p>
                                </div>
                                @if ($option->field_type === 'select')
                                    <div class="field field--full">
                                        <label for="catalog-option-{{ $option->id }}-choices">گزینه‌ها <span class="muted">(هر گزینه در یک خط)</span></label>
                                        <textarea id="catalog-option-{{ $option->id }}-choices" name="choices">{{ old('choices', implode("\n", $option->choices ?? [])) }}</textarea>
                                    </div>
                                @endif
                                <label class="choice field--full" for="catalog-option-{{ $option->id }}-required"><input id="catalog-option-{{ $option->id }}-required" type="checkbox" name="is_required" value="1" @checked((bool) old('is_required', $option->is_required))> این فیلد الزامی باشد</label>
                            @endif
                            <input type="hidden" name="is_active" value="0">
                            <label class="choice field--full" for="catalog-option-{{ $option->id }}-active"><input id="catalog-option-{{ $option->id }}-active" type="checkbox" name="is_active" value="1" @checked((bool) old('is_active', $option->is_active))> گزینه فعال باشد</label>
                        </div>
                        <div class="form-actions"><button type="submit">ذخیرهٔ گزینه</button></div>
                    </form>
                </details>
            @empty
                <p class="muted">هنوز گزینه‌ای برای این بخش ثبت نشده است.</p>
            @endforelse
        </section>
    @endforeach
@endsection
