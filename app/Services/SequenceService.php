<?php

namespace App\Services;

use App\Models\Sequence;
use Illuminate\Support\Facades\DB;

class SequenceService
{
    /**
     * Generate the next number for a named sequence using a row lock so concurrent
     * requests can never receive the same invoice number.
     */
    public function next(string $name, ?string $prefix = null, int $padding = 6): string
    {
        return DB::transaction(function () use ($name, $prefix, $padding) {
            $sequence = Sequence::query()->lockForUpdate()->firstOrCreate(
                ['name' => $name],
                ['prefix' => $prefix ?? strtoupper($name).'-', 'next_value' => 1, 'padding' => $padding]
            );

            if ($prefix !== null && $sequence->prefix !== $prefix) {
                $sequence->prefix = $prefix;
            }

            $value = $sequence->next_value;
            $sequence->next_value = $value + 1;
            $sequence->padding = $padding;
            $sequence->save();

            return $sequence->prefix.str_pad((string) $value, $sequence->padding, '0', STR_PAD_LEFT);
        });
    }
}
