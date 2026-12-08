<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class PayoutRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasAnyPermission(['shifts.payout', 'shifts.manage']) ?? false;
    }

    public function rules(): array
    {
        return [
            'amount' => ['required', 'numeric', 'gt:0'],
            'description' => ['required', 'string', 'max:300'],
            'payment_method_id' => [
                'required',
                'integer',
                \Illuminate\Validation\Rule::exists('payment_methods', 'id')->where('is_active', 1),
            ],
        ];
    }
}
