<?php

namespace Database\Seeders;

use App\Models\Unit;
use Illuminate\Database\Seeder;

class UnitSeeder extends Seeder
{
    public function run(): void
    {
        $gram = Unit::query()->updateOrCreate(['name' => 'Gram'], [
            'short_name' => 'g',
            'base_unit_id' => null,
            'conversion_factor' => 1,
            'is_active' => true,
        ]);

        $liter = Unit::query()->updateOrCreate(['name' => 'Milliliter'], [
            'short_name' => 'ml',
            'base_unit_id' => null,
            'conversion_factor' => 1,
            'is_active' => true,
        ]);

        $piece = Unit::query()->updateOrCreate(['name' => 'Piece'], [
            'short_name' => 'pc',
            'base_unit_id' => null,
            'conversion_factor' => 1,
            'is_active' => true,
        ]);

        $units = [
            ['name' => 'Kilogram', 'short_name' => 'kg', 'base_unit_id' => $gram->id, 'conversion_factor' => 1000],
            ['name' => 'Liter', 'short_name' => 'L', 'base_unit_id' => $liter->id, 'conversion_factor' => 1000],
            ['name' => 'Dozen', 'short_name' => 'dz', 'base_unit_id' => $piece->id, 'conversion_factor' => 12],
            ['name' => 'Packet', 'short_name' => 'pkt', 'base_unit_id' => null, 'conversion_factor' => 1],
            ['name' => 'Box', 'short_name' => 'box', 'base_unit_id' => null, 'conversion_factor' => 1],
            ['name' => 'Carton', 'short_name' => 'ctn', 'base_unit_id' => null, 'conversion_factor' => 1],
        ];

        foreach ($units as $unit) {
            Unit::query()->updateOrCreate(
                ['name' => $unit['name']],
                $unit + ['is_active' => true]
            );
        }
    }
}
