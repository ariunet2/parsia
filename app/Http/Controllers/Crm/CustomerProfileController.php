<?php

namespace App\Http\Controllers\Crm;

use App\Models\Customer;
use App\Models\CustomerProfileOption;
use App\Models\User;
use App\Support\UserPhone;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class CustomerProfileController
{
    private const PROVINCES = [
        'آذربایجان شرقی', 'آذربایجان غربی', 'اردبیل', 'اصفهان', 'البرز', 'ایلام', 'بوشهر',
        'تهران', 'چهارمحال و بختیاری', 'خراسان جنوبی', 'خراسان رضوی', 'خراسان شمالی',
        'خوزستان', 'زنجان', 'سمنان', 'سیستان و بلوچستان', 'فارس', 'قزوین', 'قم',
        'کردستان', 'کرمان', 'کرمانشاه', 'کهگیلویه و بویراحمد', 'گلستان', 'گیلان',
        'لرستان', 'مازندران', 'مرکزی', 'هرمزگان', 'همدان', 'یزد',
    ];

    public function create(Request $request): View
    {
        Gate::authorize('create', Customer::class);

        return $this->form($request, new Customer(['assigned_user_id' => $request->user()->id]));
    }

    public function edit(Request $request, Customer $customer): View
    {
        Gate::authorize('update', $customer);

        return $this->form($request, $customer);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('create', Customer::class);

        return $this->save($request, new Customer);
    }

    public function update(Request $request, Customer $customer): RedirectResponse
    {
        Gate::authorize('update', $customer);

        return $this->save($request, $customer);
    }

    public function storeNote(Request $request, Customer $customer): RedirectResponse
    {
        Gate::authorize('update', $customer);
        $data = $request->validate(['body' => ['required', 'string', 'max:5000']], [], ['body' => 'یادداشت']);
        $customer->notes()->create($data + ['author_id' => $request->user()->id]);

        return redirect()->route('crm.customers.show', $customer)->with('status', 'یادداشت ثبت شد.');
    }

    private function form(Request $request, Customer $customer): View
    {
        $sourceManaged = $customer->exists && $customer->accountingIdentities()->exists();
        $profile = $customer->profile ?? [];
        $selected = [
            ...($profile['tags'] ?? []),
            ...array_keys($profile['fields'] ?? []),
            $profile['business_type'] ?? null,
            $profile['customer_group'] ?? null,
            $profile['relationship_status'] ?? null,
        ];

        return view('crm.customer-form', [
            'customer' => $customer,
            'options' => CustomerProfileOption::where(function ($query) use ($selected): void {
                $query->where('is_active', true)->orWhereIn('id', array_filter($selected));
            })->orderBy('name')->get()->groupBy('kind'),
            'provinces' => self::PROVINCES,
            'assignees' => $this->assignees(),
            'sourceManaged' => $sourceManaged,
            'sourceMobileLocked' => $this->sourceMobileLocked($customer, $sourceManaged),
            'canContact' => $this->canContact($request, $customer),
        ]);
    }

    private function save(Request $request, Customer $customer): RedirectResponse
    {
        try {
            $customer = DB::transaction(function () use ($request, $customer): Customer {
                if ($customer->exists) {
                    $customer = Customer::lockForUpdate()->findOrFail($customer->id);
                    Gate::authorize('update', $customer);
                }

                $sourceManaged = $customer->exists && $customer->accountingIdentities()->exists();
                $canContact = $this->canContact($request, $customer);
                $rules = $sourceManaged ? [] : [
                    'first_name' => ['nullable', 'string', 'max:255'],
                    'last_name' => ['nullable', 'string', 'max:255'],
                    'company_name' => ['nullable', 'string', 'max:255'],
                ];
                if ($canContact) {
                    $province = array_filter([...self::PROVINCES, $customer->province]);
                    $rules += [
                        'address' => ['nullable', 'string', 'max:2000'],
                        'province' => ['nullable', Rule::in($province)],
                        'region' => ['nullable', 'string', 'max:255'],
                    ];
                    if (! $sourceManaged) {
                        $rules['city'] = ['nullable', 'string', 'max:255'];
                    }
                    if (! $this->sourceMobileLocked($customer, $sourceManaged)) {
                        if (is_string($request->input('mobile'))) {
                            $request->merge(['mobile' => UserPhone::normalize($request->input('mobile')) ?: null]);
                        }
                        $rules['mobile'] = ['nullable', 'regex:'.UserPhone::PATTERN, Rule::unique('customers')->ignore($customer)];
                    }
                }

                $assignees = $this->assignees();
                if ($assignees !== null) {
                    $allowed = $assignees->pluck('id')->push($customer->assigned_user_id)->filter();
                    $rules['assigned_user_id'] = ['nullable', 'integer', Rule::in($allowed)];
                }

                $data = $request->validate($rules, [
                    'mobile.regex' => 'شماره موبایل ایران را وارد کنید.',
                    'mobile.unique' => 'این شماره موبایل قبلاً ثبت شده است.',
                ], trans('customer_profile.attributes', [], 'fa'));
                if (! $sourceManaged) {
                    $name = trim(implode(' ', array_filter([$data['first_name'] ?? null, $data['last_name'] ?? null])));
                    $data['display_name'] = $name !== '' ? $name : ($data['company_name'] ?? '');
                    if ($data['display_name'] === '') {
                        if (! $customer->exists || $customer->first_name || $customer->last_name || $customer->company_name) {
                            throw ValidationException::withMessages(['first_name' => 'نام مشتری یا نام مجموعه را وارد کنید.']);
                        }
                        $data['display_name'] = $customer->display_name;
                    }
                    if (mb_strlen($data['display_name']) > 255) {
                        throw ValidationException::withMessages(['last_name' => 'نام کامل مشتری باید حداکثر ۲۵۵ نویسه باشد.']);
                    }
                }
                if (! $customer->exists && $assignees === null) {
                    $data['assigned_user_id'] = $request->user()->id;
                }
                if (! $sourceManaged && array_key_exists('mobile', $data) &&
                    ($data['mobile'] !== null || $customer->mobile !== null)) {
                    $data['phone'] = $data['mobile'];
                }

                $data['profile'] = $this->profile($request, $customer);
                $customer->fill($data)->save();

                return $customer;
            });
        } catch (UniqueConstraintViolationException $exception) {
            if (! str_contains($exception->getMessage(), 'customers_mobile_unique') &&
                ! str_contains($exception->getMessage(), 'customers.mobile')) {
                throw $exception;
            }
            throw ValidationException::withMessages(['mobile' => 'این شماره موبایل قبلاً ثبت شده است.']);
        }

        return redirect()->route('crm.customers.show', $customer)->with('status', 'پروندهٔ مشتری ذخیره شد.');
    }

    private function profile(Request $request, Customer $customer): array
    {
        $options = CustomerProfileOption::orderBy('id')->sharedLock()->get()->groupBy('kind');
        $previous = $customer->profile ?? [];
        $rules = ['profile' => ['nullable', 'array:business_type,customer_group,relationship_status,tags,fields']];
        foreach (['business_type', 'customer_group', 'relationship_status'] as $kind) {
            $allowed = $options->get($kind, collect())->where('is_active', true)->pluck('id')->push($previous[$kind] ?? null)->filter();
            $rules["profile.$kind"] = ['nullable', 'integer', Rule::in($allowed)];
        }

        $allowedTags = $options->get('tag', collect())->where('is_active', true)->pluck('id')->merge($previous['tags'] ?? []);
        $rules['profile.tags'] = ['nullable', 'array'];
        $rules['profile.tags.*'] = ['integer', 'distinct', Rule::in($allowedTags)];
        $fields = $options->get('field', collect())->where('is_active', true);
        $rules['profile.fields'] = ['bail', 'nullable', 'array', function ($attribute, $value, $fail) use ($fields): void {
            if (array_diff(array_keys($value), $fields->pluck('id')->all())) {
                $fail('یکی از فیلدهای اختصاصی در دسترس نیست.');
            }
        }];
        $attributes = trans('customer_profile.attributes', [], 'fa');
        foreach ($fields as $field) {
            $key = "profile.fields.{$field->id}";
            $attributes[$key] = $field->name;
            $rules[$key] = [
                $field->is_required ? 'required' : 'nullable',
                ...match ($field->field_type) {
                    'number' => ['numeric', 'max:999999999999999', 'min:-999999999999999'],
                    'date' => ['date_format:Y-m-d'],
                    'select' => ['string', Rule::in(array_filter([...($field->choices ?? []), $previous['fields'][$field->id] ?? null], fn ($value) => $value !== null))],
                    default => ['string', 'max:2000'],
                },
            ];
        }

        $data = Validator::make($request->all(), $rules, [], $attributes)->validate()['profile'] ?? [];
        $profile = [];
        foreach (['business_type', 'customer_group', 'relationship_status'] as $kind) {
            $profile[$kind] = isset($data[$kind]) ? (int) $data[$kind] : null;
        }
        $profile['tags'] = array_map('intval', array_values($data['tags'] ?? []));
        $profile['fields'] = collect($previous['fields'] ?? [])->except($fields->pluck('id')->all())
            ->union(collect($data['fields'] ?? [])->only($fields->pluck('id')->all())->filter(fn ($value) => $value !== null))
            ->all();

        return $profile;
    }

    private function assignees(): ?\Illuminate\Support\Collection
    {
        if (! Gate::allows('assign', Customer::class)) {
            return null;
        }

        return User::query()->with('roles.permissions')->whereNull('disabled_at')->orderBy('name')->orderBy('id')->get()
            ->filter(fn (User $user) => Gate::forUser($user)->allows('viewAny', Customer::class))->values();
    }

    private function canContact(Request $request, Customer $customer): bool
    {
        return $customer->exists ? Gate::allows('viewContact', $customer)
            : $request->user()->hasPermission('crm.customers.fields.contact.view');
    }

    private function sourceMobileLocked(Customer $customer, bool $sourceManaged): bool
    {
        return $sourceManaged && preg_match(UserPhone::PATTERN, UserPhone::normalize($customer->phone ?? '')) === 1;
    }
}
