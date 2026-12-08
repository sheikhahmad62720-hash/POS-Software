<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasPermission('settings.manage') ?? false;
    }

    public function rules(): array
    {
        return [
            'business.name' => ['required', 'string', 'max:150'],
            'business.tagline' => ['nullable', 'string', 'max:150'],
            'business.phone' => ['nullable', 'string', 'max:40'],
            'business.email' => ['nullable', 'email', 'max:150'],
            'business.address' => ['nullable', 'string', 'max:500'],
            'business.currency' => ['required', 'string', 'max:10'],
            'business.currency_symbol' => ['required', 'string', 'max:10'],
            'business.timezone' => ['required', 'timezone'],
            'pos.invoice_prefix' => ['required', 'string', 'max:20'],
            'pos.receipt_header' => ['nullable', 'string', 'max:300'],
            'pos.receipt_footer' => ['nullable', 'string', 'max:300'],
            'pos.thermal_width' => ['required', 'integer', Rule::in([58, 80])],
            'pos.credit_enabled' => ['boolean'],
            'pos.max_discount_percent' => ['required', 'numeric', 'min:0', 'max:100'],
            'tax.enabled' => ['boolean'],
            'tax.inclusive' => ['boolean'],
            'tax.default_rate' => ['required', 'numeric', 'min:0', 'max:100'],
            'inventory.expiry_alert_days' => ['required', 'integer', 'min:1', 'max:365'],
            'inventory.allow_negative_stock' => ['boolean'],
            'purchase.invoice_prefix' => ['required', 'string', 'max:20'],
            'returns.sale_prefix' => ['required', 'string', 'max:20'],
            'returns.purchase_prefix' => ['required', 'string', 'max:20'],
            'appearance.default_theme' => ['required', 'in:light,dark'],
        ];
    }
}
