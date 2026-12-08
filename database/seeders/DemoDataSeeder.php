<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Customer;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\Unit;
use Illuminate\Database\Seeder;

/**
 * Optional catalogue seed for development and UI verification.
 * No sales, expenses or stock movements are fabricated.
 * Run with: php artisan db:seed --class=DemoDataSeeder
 */
class DemoDataSeeder extends Seeder
{
    public function run(): void
    {
        $categories = [
            'Grocery' => 'Staples, pulses, flour, rice and cooking essentials.',
            'Beverages' => 'Soft drinks, juices, tea and coffee.',
            'Snacks' => 'Chips, biscuits, chocolates and confectionery.',
            'Dairy Products' => 'Milk, butter, cheese and yoghurt.',
            'Cosmetics' => 'Skin care, hair care and beauty products.',
            'Household Items' => 'Cleaning and home care supplies.',
            'Bakery' => 'Breads, cakes and baked goods.',
            'Personal Care' => 'Soaps, toothpaste and daily hygiene.',
        ];

        foreach ($categories as $name => $description) {
            Category::query()->updateOrCreate(['name' => $name], ['description' => $description, 'is_active' => true]);
        }

        $piece = Unit::query()->where('short_name', 'pc')->first();
        $kg = Unit::query()->where('short_name', 'kg')->first();
        $liter = Unit::query()->where('short_name', 'L')->first();

        $products = [
            ['Grocery', 'Basmati Rice 5kg', 'GRC-0001', '8901001000011', 1150, 1299, 5, $piece, 40, 8],
            ['Grocery', 'Chakki Atta 10kg', 'GRC-0002', '8901001000028', 980, 1120, 5, $piece, 25, 6],
            ['Grocery', 'Toor Dal 1kg', 'GRC-0003', '8901001000035', 310, 365, 5, $kg, 30, 5],
            ['Grocery', 'Sunflower Oil 1L', 'GRC-0004', '8901001000042', 520, 610, 5, $liter, 22, 6],
            ['Beverages', 'Cola 1.5L', 'BEV-0001', '8901002000010', 150, 190, 5, $piece, 60, 12],
            ['Beverages', 'Mango Juice 1L', 'BEV-0002', '8901002000027', 180, 225, 5, $piece, 35, 10],
            ['Beverages', 'Green Tea 100 Bags', 'BEV-0003', '8901002000034', 420, 499, 5, $piece, 18, 4],
            ['Snacks', 'Potato Chips Salted', 'SNK-0001', '8901003000019', 60, 80, 5, $piece, 90, 24],
            ['Snacks', 'Chocolate Biscuits', 'SNK-0002', '8901003000026', 90, 120, 5, $piece, 55, 15],
            ['Snacks', 'Salted Peanuts 200g', 'SNK-0003', '8901003000033', 140, 175, 5, $piece, 20, 5],
            ['Dairy Products', 'Full Cream Milk 1L', 'DRY-0001', '8901004000018', 260, 300, 5, $piece, 30, 8],
            ['Dairy Products', 'Butter 200g', 'DRY-0002', '8901004000025', 520, 599, 5, $piece, 12, 4],
            ['Dairy Products', 'Cheddar Cheese 200g', 'DRY-0003', '8901004000032', 740, 849, 5, $piece, 8, 3],
            ['Cosmetics', 'Face Wash 100ml', 'COS-0001', '8901005000017', 380, 460, 5, $piece, 16, 4],
            ['Cosmetics', 'Body Lotion 400ml', 'COS-0002', '8901005000024', 620, 749, 5, $piece, 10, 3],
            ['Household Items', 'Dishwash Liquid 750ml', 'HHL-0001', '8901006000016', 240, 295, 5, $piece, 26, 6],
            ['Household Items', 'Floor Cleaner 1L', 'HHL-0002', '8901006000023', 330, 399, 5, $piece, 14, 4],
            ['Bakery', 'Whole Wheat Bread', 'BKR-0001', '8901007000015', 120, 150, 5, $piece, 18, 6],
            ['Bakery', 'Butter Croissant', 'BKR-0002', '8901007000022', 80, 110, 5, $piece, 12, 5],
            ['Personal Care', 'Toothpaste 150g', 'PSC-0001', '8901008000014', 180, 225, 5, $piece, 32, 8],
            ['Personal Care', 'Bath Soap 100g', 'PSC-0002', '8901008000021', 85, 110, 5, $piece, 48, 12],
        ];

        foreach ($products as [$category, $name, $sku, $barcode, $cost, $price, $tax, $unit, $stock, $min]) {
            Product::query()->updateOrCreate(['sku' => $sku], [
                'category_id' => Category::query()->where('name', $category)->value('id'),
                'unit_id' => $unit?->id ?? Unit::query()->value('id'),
                'name' => $name,
                'barcode' => $barcode,
                'cost_price' => $cost,
                'selling_price' => $price,
                'wholesale_price' => round($price * 0.95, 2),
                'tax_rate' => $tax,
                'stock_quantity' => $stock,
                'min_stock_level' => $min,
                'track_expiry' => in_array($category, ['Dairy Products', 'Bakery'], true),
                'expiry_date' => in_array($category, ['Dairy Products', 'Bakery'], true) ? now()->addDays(20)->toDateString() : null,
                'is_active' => true,
            ]);
        }

        $suppliers = [
            ['name' => 'Al-Madina Traders', 'company_name' => 'Al-Madina Traders', 'phone' => '0300-1234567', 'email' => 'sales@almadina.example', 'address' => 'Wholesale Market, Lahore'],
            ['name' => 'Metro Supply Co.', 'company_name' => 'Metro Supply Co.', 'phone' => '0321-7654321', 'email' => 'orders@metro.example', 'address' => 'Industrial Area, Karachi'],
            ['name' => 'Fresh Dairy Distributors', 'company_name' => 'Fresh Dairy', 'phone' => '0333-1112223', 'email' => 'deliveries@freshdairy.example', 'address' => 'Model Town, Lahore'],
        ];

        foreach ($suppliers as $supplier) {
            Supplier::query()->updateOrCreate(['name' => $supplier['name']], $supplier + ['is_active' => true]);
        }

        $customers = [
            ['name' => 'Walk-in Customer', 'phone' => null, 'address' => null],
            ['name' => 'Ahmed Khan', 'phone' => '0300-5556677', 'address' => 'Gulberg, Lahore'],
            ['name' => 'Fatima Bibi', 'phone' => '0311-8889900', 'address' => 'Johar Town, Lahore'],
        ];

        foreach ($customers as $customer) {
            Customer::query()->firstOrCreate(['name' => $customer['name']], $customer + ['is_active' => true]);
        }
    }
}
