<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StorePurchaseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasPermission('purchases.create') ?? false;
    }

    public function rules(): array
    {
        return [
            'supplier_id' => ['required', 'integer', 'exists:suppliers,id'],
            'purchase_date' => ['nullable', 'date'],
            'status' => ['nullable', 'in:draft,received'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'additional_charges' => ['nullable', 'numeric', 'min:0'],
            'discount_amount' => ['nullable', 'numeric', 'min:0'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'integer', 'exists:products,id'],
            'items.*.unit_id' => ['required', 'integer', 'exists:units,id'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0'],
            'items.*.unit_cost' => ['required', 'numeric', 'min:0'],
            'items.*.discount_amount' => ['nullable', 'numeric', 'min:0'],
            'items.*.tax_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'items.*.conversion_factor' => ['nullable', 'numeric', 'gt:0'],
            'items.*.stock_quantity' => ['nullable', 'numeric', 'gt:0'],
            'items.*.expiry_date' => ['nullable', 'date'],
            'payments' => ['nullable', 'array'],
            'payments.*.payment_method_id' => [
                'required_with:payments',
                'integer',
                \Illuminate\Validation\Rule::exists('payment_methods', 'id')->where('is_active', 1),
            ],
            'payments.*.amount' => ['required_with:payments', 'numeric', 'min:0'],
            'payments.*.reference' => ['nullable', 'string', 'max:120'],
        ];
    }
}
