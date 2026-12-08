<?php

namespace Database\Seeders;

use App\Models\Setting;
use Illuminate\Database\Seeder;

class SettingSeeder extends Seeder
{
    public function run(): void
    {
        $settings = [
            ['group' => 'business', 'key' => 'business.name', 'value' => 'Shop 365', 'type' => 'string', 'label' => 'Business name'],
            ['group' => 'business', 'key' => 'business.tagline', 'value' => 'Smart Shopping, Smarter Management', 'type' => 'string', 'label' => 'Tagline'],
            ['group' => 'business', 'key' => 'business.phone', 'value' => '', 'type' => 'string', 'label' => 'Phone'],
            ['group' => 'business', 'key' => 'business.email', 'value' => '', 'type' => 'string', 'label' => 'Email'],
            ['group' => 'business', 'key' => 'business.address', 'value' => '', 'type' => 'string', 'label' => 'Address'],
            ['group' => 'business', 'key' => 'business.logo_path', 'value' => null, 'type' => 'string', 'label' => 'Logo'],
            ['group' => 'business', 'key' => 'business.currency', 'value' => 'PKR', 'type' => 'string', 'label' => 'Currency code'],
            ['group' => 'business', 'key' => 'business.currency_symbol', 'value' => 'Rs', 'type' => 'string', 'label' => 'Currency symbol'],
            ['group' => 'business', 'key' => 'business.timezone', 'value' => 'Asia/Karachi', 'type' => 'string', 'label' => 'Timezone'],

            ['group' => 'pos', 'key' => 'pos.invoice_prefix', 'value' => 'INV-', 'type' => 'string', 'label' => 'Invoice prefix'],
            ['group' => 'pos', 'key' => 'pos.receipt_header', 'value' => 'Thank you for shopping with us', 'type' => 'string', 'label' => 'Receipt header'],
            ['group' => 'pos', 'key' => 'pos.receipt_footer', 'value' => 'Thank you! Please visit again.', 'type' => 'string', 'label' => 'Receipt footer'],
            ['group' => 'pos', 'key' => 'pos.thermal_width', 'value' => '80', 'type' => 'int', 'label' => 'Thermal paper width (mm)'],
            ['group' => 'pos', 'key' => 'pos.credit_enabled', 'value' => '0', 'type' => 'bool', 'label' => 'Enable customer credit'],
            ['group' => 'pos', 'key' => 'pos.max_discount_percent', 'value' => '100', 'type' => 'decimal', 'label' => 'Maximum order discount (%)'],

            ['group' => 'tax', 'key' => 'tax.enabled', 'value' => '1', 'type' => 'bool', 'label' => 'Enable tax'],
            ['group' => 'tax', 'key' => 'tax.default_rate', 'value' => '0', 'type' => 'decimal', 'label' => 'Default tax rate (%)'],
            ['group' => 'tax', 'key' => 'tax.inclusive', 'value' => '0', 'type' => 'bool', 'label' => 'Prices include tax'],

            ['group' => 'inventory', 'key' => 'inventory.expiry_alert_days', 'value' => '30', 'type' => 'int', 'label' => 'Expiry alert window (days)'],
            ['group' => 'inventory', 'key' => 'inventory.allow_negative_stock', 'value' => '0', 'type' => 'bool', 'label' => 'Allow negative stock'],

            ['group' => 'appearance', 'key' => 'appearance.brand_color', 'value' => '#059669', 'type' => 'string', 'label' => 'Brand color'],
            ['group' => 'appearance', 'key' => 'appearance.default_theme', 'value' => 'light', 'type' => 'string', 'label' => 'Default theme'],

            ['group' => 'purchase', 'key' => 'purchase.invoice_prefix', 'value' => 'PUR-', 'type' => 'string', 'label' => 'Purchase prefix'],
            ['group' => 'returns', 'key' => 'returns.sale_prefix', 'value' => 'RET-', 'type' => 'string', 'label' => 'Sales return prefix'],
            ['group' => 'returns', 'key' => 'returns.purchase_prefix', 'value' => 'PRET-', 'type' => 'string', 'label' => 'Purchase return prefix'],
        ];

        foreach ($settings as $setting) {
            Setting::query()->updateOrCreate(
                ['key' => $setting['key']],
                [
                    'group_name' => $setting['group'],
                    'value' => $setting['value'],
                    'type' => $setting['type'],
                    'label' => $setting['label'],
                ]
            );
        }
    }
}
