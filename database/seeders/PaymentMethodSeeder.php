<?php

namespace Database\Seeders;

use App\Models\ExpenseCategory;
use App\Models\PaymentMethod;
use Illuminate\Database\Seeder;

class PaymentMethodSeeder extends Seeder
{
    public function run(): void
    {
        $methods = [
            ['name' => 'Cash', 'code' => 'cash', 'type' => 'cash', 'is_cash' => true, 'requires_reference' => false, 'sort_order' => 1],
            ['name' => 'Card', 'code' => 'card', 'type' => 'card', 'is_cash' => false, 'requires_reference' => true, 'sort_order' => 2],
            ['name' => 'Bank Transfer', 'code' => 'bank', 'type' => 'bank', 'is_cash' => false, 'requires_reference' => true, 'sort_order' => 3],
            ['name' => 'JazzCash / Easypaisa', 'code' => 'mobile_wallet', 'type' => 'mobile', 'is_cash' => false, 'requires_reference' => true, 'sort_order' => 4],
        ];

        foreach ($methods as $method) {
            PaymentMethod::query()->updateOrCreate(['code' => $method['code']], $method + ['is_active' => true]);
        }

        $categories = [
            ['name' => 'Rent', 'description' => 'Shop rent and utilities'],
            ['name' => 'Utilities', 'description' => 'Electricity, gas, water and internet'],
            ['name' => 'Salaries', 'description' => 'Staff salaries and wages'],
            ['name' => 'Transport', 'description' => 'Delivery and transport costs'],
            ['name' => 'Maintenance', 'description' => 'Repairs and maintenance'],
            ['name' => 'Miscellaneous', 'description' => 'Other operating expenses'],
        ];

        foreach ($categories as $category) {
            ExpenseCategory::query()->updateOrCreate(['name' => $category['name']], $category + ['is_active' => true]);
        }
    }
}
