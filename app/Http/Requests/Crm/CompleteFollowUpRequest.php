<?php

namespace App\Http\Requests\Crm;

use App\Models\Customer;
use App\Models\CustomerFollowUp;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class CompleteFollowUpRequest extends FormRequest
{
    public function authorize(): bool
    {
        $customer = $this->route('customer');
        $followUp = $this->route('followUp');
        if (! $customer instanceof Customer || ! $followUp instanceof CustomerFollowUp) {
            return false;
        }
        if ((int) $followUp->customer_id !== (int) $customer->id) {
            abort(404);
        }

        return Gate::allows('complete', $followUp);
    }

    public function rules(): array
    {
        return ['result' => ['required', 'string', 'max:5000']];
    }

    public function messages(): array
    {
        return [
            'result.required' => 'نتیجهٔ پیگیری را وارد کنید.',
            'result.string' => 'نتیجهٔ پیگیری باید متن باشد.',
            'result.max' => 'نتیجهٔ پیگیری حداکثر :max نویسه می‌پذیرد.',
        ];
    }
}
