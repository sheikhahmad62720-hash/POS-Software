<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreUnitRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasPermission('units.manage') ?? false;
    }

    public function rules(): array
    {
        $unitId = $this->route('unit')?->id;

        return [
            'name' => ['required', 'string', 'max:80', Rule::unique('units', 'name')->ignore($unitId)],
            'short_name' => ['required', 'string', 'max:20', Rule::unique('units', 'short_name')->ignore($unitId)],
            'conversion_factor' => ['required', 'numeric', 'gt:0'],
            'base_unit_id' => ['nullable', 'integer', 'exists:units,id'],
            'is_active' => ['boolean'],
        ];
    }
}
