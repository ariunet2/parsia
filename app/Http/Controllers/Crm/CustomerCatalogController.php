<?php

namespace App\Http\Controllers\Crm;

use App\Models\Customer;
use App\Models\CustomerProfileOption;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class CustomerCatalogController
{
    public function index(): View
    {
        Gate::authorize('manageCatalog', Customer::class);

        return view('crm.customer-catalog', ['options' => CustomerProfileOption::orderBy('name')->get()->groupBy('kind')]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('manageCatalog', Customer::class);

        return $this->save($request, new CustomerProfileOption);
    }

    public function update(Request $request, CustomerProfileOption $option): RedirectResponse
    {
        Gate::authorize('manageCatalog', Customer::class);

        return $this->save($request, $option);
    }

    private function save(Request $request, CustomerProfileOption $option): RedirectResponse
    {
        try {
            DB::transaction(function () use ($request, $option): void {
                if ($option->exists) {
                    $option = CustomerProfileOption::lockForUpdate()->findOrFail($option->id);
                }
                $request->mergeIfMissing($option->exists
                    ? ['kind' => $option->kind, 'field_type' => $option->field_type]
                    : ['is_active' => true]);
                $data = $request->validate([
                    'kind' => ['required', Rule::in($option->exists ? [$option->kind] : CustomerProfileOption::KINDS)],
                    'name' => ['required', 'string', 'max:120'],
                    'is_active' => ['required', 'boolean'],
                ], [], ['kind' => 'دسته‌بندی', 'name' => 'نام', 'is_active' => 'وضعیت']);
                $uniqueName = Rule::unique('customer_profile_options')->where('kind', $data['kind'])->ignore($option);
                $request->validate(['name' => [$uniqueName]], ['name.unique' => 'این نام قبلاً در همین دسته ثبت شده است.']);

                if ($data['kind'] === 'field') {
                    $fieldTypes = $option->exists ? [$option->field_type] : ['text', 'number', 'date', 'select'];
                    $field = $request->validate([
                        'field_type' => ['required', Rule::in($fieldTypes)],
                        'is_required' => ['sometimes', 'boolean'],
                        'choices' => ['required_if:field_type,select', 'nullable', 'string', 'max:5000'],
                    ], [], ['field_type' => 'نوع فیلد', 'choices' => 'گزینه‌ها']);
                    $data['field_type'] = $field['field_type'];
                    $data['is_required'] = $request->boolean('is_required');
                    if ($field['field_type'] === 'select') {
                        $choices = array_values(array_unique(array_filter(array_map('trim', preg_split('/\R/u', $field['choices'])), fn ($line) => $line !== '')));
                        if (count($choices) < 1 || count($choices) > 50 || collect($choices)->contains(fn ($choice) => mb_strlen($choice) > 120)) {
                            throw ValidationException::withMessages(['choices' => '۱ تا ۵۰ گزینه وارد کنید. هر گزینه حداکثر ۱۲۰ نویسه باشد.']);
                        }
                        $data['choices'] = $choices;
                    }
                }

                $option->fill($data)->save();
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['name' => 'این نام قبلاً در همین دسته ثبت شده است.']);
        }

        return redirect()->route('crm.customers.catalog.index')->with('status', 'دسته‌بندی ذخیره شد.');
    }
}
