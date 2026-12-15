<?php

namespace App\Http\Requests\Crm;

use App\Crm\Activity\ActivityLabels;
use App\Crm\Activity\ActivityTime;
use App\Models\Customer;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class StoreFollowUpRequest extends FormRequest
{
    public function authorize(): bool
    {
        $customer = $this->route('customer');

        return $customer instanceof Customer && Gate::allows('crm.activity.create', $customer);
    }

    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:200'],
            'date' => ['required', 'string', 'max:20', function (string $attribute, mixed $value, \Closure $fail): void {
                if (is_string($value) && is_string($this->input('time')) && ActivityTime::parse($value, $this->input('time')) !== null) {
                    return;
                }

                $fail('تاریخ و ساعت معتبر نیست.');
            }],
            'time' => ['required', 'string', 'regex:/^[0-9۰-۹٠-٩]{2}:[0-9۰-۹٠-٩]{2}$/u'],
            'priority' => ['required', Rule::in(array_keys(ActivityLabels::PRIORITIES))],
            'kind' => ['nullable', Rule::in(array_keys(ActivityLabels::FOLLOW_UP_KINDS))],
            'assigned_user_id' => ['nullable', 'integer', 'exists:users,id'],
        ];
    }

    public function messages(): array
    {
        return [
            'required' => 'وارد کردن «:attribute» الزامی است.',
            'string' => '«:attribute» باید متن باشد.',
            'max' => '«:attribute» حداکثر :max نویسه می‌پذیرد.',
            'in' => 'اولویت انتخاب‌شده معتبر نیست.',
            'integer' => 'کاربر انتخاب‌شده معتبر نیست.',
            'exists' => 'کاربر انتخاب‌شده پیدا نشد.',
            'regex' => 'ساعت پیگیری را با قالب ۰۹:۳۰ وارد کنید.',
        ];
    }

    public function attributes(): array
    {
        return [
            'title' => 'عنوان پیگیری',
            'date' => 'تاریخ پیگیری',
            'time' => 'ساعت پیگیری',
            'priority' => 'اولویت',
        ];
    }
}
