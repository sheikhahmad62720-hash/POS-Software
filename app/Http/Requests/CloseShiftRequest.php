<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class CloseShiftRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        $shift = $this->route('shift');

        if (! $user) {
            return false;
        }

        if ($user->hasPermission('shifts.manage')) {
            return true;
        }

        return $shift && (int) $shift->user_id === (int) $user->id
            && $user->hasPermission('shifts.close');
    }

    public function rules(): array
    {
        return [
            'actual_cash' => ['required', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
