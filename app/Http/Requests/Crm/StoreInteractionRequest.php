<?php

namespace App\Http\Requests\Crm;

use App\Crm\Activity\ActivityLabels;
use App\Crm\Activity\ActivityTime;
use App\Models\Customer;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class StoreInteractionRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if ($this->filled('next_action') || $this->filled('next_date') || $this->filled('next_time')) {
            $priority = $this->input('priority');
            $this->merge(['priority' => $priority === null || $priority === '' ? 'normal' : $priority]);
        }
    }

    public function authorize(): bool
    {
        $customer = $this->route('customer');

        return $customer instanceof Customer && Gate::allows('crm.activity.create', $customer);
    }

    public function rules(): array
    {
        return [
            'type' => ['required', Rule::in(array_keys(ActivityLabels::TYPES))],
            'date' => ['required', 'string', 'max:20', function (string $attribute, mixed $value, \Closure $fail): void {
                if (is_string($value) && is_string($this->input('time')) && ActivityTime::parse($value, $this->input('time')) !== null) {
                    return;
                }

                $fail('تاریخ و ساعت معتبر نیست.');
            }],
            'time' => ['required', 'string', 'regex:/^[0-9۰-۹٠-٩]{2}:[0-9۰-۹٠-٩]{2}$/u'],
            'subject' => ['required', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'outcome' => ['required', Rule::in(array_keys(ActivityLabels::OUTCOMES))],
            'user_id' => ['nullable', 'integer', 'exists:users,id'],
            'next_action' => ['nullable', 'string', 'max:200', 'required_with:next_date,next_time'],
            'next_date' => ['nullable', 'string', 'max:20', 'required_with:next_action,next_time', function (string $attribute, mixed $value, \Closure $fail): void {
                if ($value === null && ! $this->filled('next_action') && ! $this->filled('next_time')) {
                    return;
                }

                if (is_string($value) && is_string($this->input('next_time')) && ActivityTime::parse($value, $this->input('next_time')) !== null) {
                    return;
                }

                $fail('تاریخ و ساعت پیگیری معتبر نیست.');
            }],
            'next_time' => ['nullable', 'string', 'regex:/^[0-9۰-۹٠-٩]{2}:[0-9۰-۹٠-٩]{2}$/u', 'required_with:next_action,next_date'],
            'priority' => ['nullable', Rule::in(array_keys(ActivityLabels::PRIORITIES))],
            'assigned_user_id' => ['nullable', 'integer', 'exists:users,id'],
            'next_kind' => ['nullable', Rule::in(array_keys(ActivityLabels::FOLLOW_UP_KINDS))],
        ];
    }

    public function messages(): array
    {
        return [
            'required' => 'وارد کردن «:attribute» الزامی است.',
            'required_with' => 'برای ثبت اقدام بعدی، «:attribute» را وارد کنید.',
            'string' => '«:attribute» باید متن باشد.',
            'max' => '«:attribute» حداکثر :max نویسه می‌پذیرد.',
            'in' => 'گزینهٔ انتخاب‌شده برای «:attribute» معتبر نیست.',
            'integer' => 'کاربر انتخاب‌شده معتبر نیست.',
            'exists' => 'کاربر انتخاب‌شده پیدا نشد.',
            'regex' => '«:attribute» را با قالب ۰۹:۳۰ وارد کنید.',
        ];
    }

    public function attributes(): array
    {
        return [
            'type' => 'نوع ارتباط',
            'date' => 'تاریخ ارتباط',
            'time' => 'ساعت ارتباط',
            'subject' => 'موضوع',
            'notes' => 'شرح مکالمه',
            'outcome' => 'نتیجهٔ ارتباط',
            'next_action' => 'اقدام بعدی',
            'next_date' => 'تاریخ اقدام بعدی',
            'next_time' => 'ساعت اقدام بعدی',
            'priority' => 'اولویت',
        ];
    }
}
