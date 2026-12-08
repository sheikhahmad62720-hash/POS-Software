<?php

namespace App\Services;

use App\Models\Setting;
use Illuminate\Support\Facades\Cache;

class SettingService
{
    private const CACHE_KEY = 'shop365.settings';

    /**
     * @return array<string, mixed>
     */
    public function all(): array
    {
        return Cache::rememberForever(self::CACHE_KEY, function () {
            return Setting::query()->get()->mapWithKeys(function (Setting $setting) {
                return [$setting->key => $setting->castedValue()];
            })->all();
        });
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return $this->all()[$key] ?? $default;
    }

    public function bool(string $key, bool $default = false): bool
    {
        $value = $this->get($key);

        return $value === null ? $default : filter_var($value, FILTER_VALIDATE_BOOLEAN);
    }

    public function decimal(string $key, float $default = 0): float
    {
        $value = $this->get($key);

        return $value === null ? $default : (float) $value;
    }

    public function set(string $key, mixed $value): void
    {
        $setting = Setting::query()->firstOrNew(['key' => $key]);

        if (! $setting->exists) {
            $setting->group_name = explode('.', $key)[0];
            $setting->type = is_bool($value) ? 'bool' : (is_numeric($value) ? 'decimal' : 'string');
        }

        $setting->value = is_bool($value) ? ($value ? '1' : '0') : (string) $value;
        $setting->save();

        $this->flush();
    }

    /**
     * @param  array<string, mixed>  $values
     */
    public function setMany(array $values): void
    {
        foreach ($values as $key => $value) {
            $setting = Setting::query()->firstOrNew(['key' => $key]);

            if (! $setting->exists) {
                $setting->group_name = explode('.', $key)[0];
                $setting->type = is_bool($value) ? 'bool' : 'string';
            }

            $setting->value = is_bool($value) ? ($value ? '1' : '0') : (is_null($value) ? null : (string) $value);
            $setting->save();
        }

        $this->flush();
    }

    public function flush(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    /**
     * Settings that are safe to expose to the frontend.
     *
     * @return array<string, mixed>
     */
    public function shared(): array
    {
        $all = $this->all();

        return [
            'business' => [
                'name' => $all['business.name'] ?? 'Shop 365',
                'tagline' => $all['business.tagline'] ?? 'Smart Shopping, Smarter Management',
                'phone' => $all['business.phone'] ?? '',
                'email' => $all['business.email'] ?? '',
                'address' => $all['business.address'] ?? '',
                'logo_url' => ! empty($all['business.logo_path']) ? asset('storage/'.$all['business.logo_path']) : null,
                'currency' => $all['business.currency'] ?? 'PKR',
                'currency_symbol' => $all['business.currency_symbol'] ?? 'Rs',
            ],
            'pos' => [
                'credit_enabled' => filter_var($all['pos.credit_enabled'] ?? false, FILTER_VALIDATE_BOOLEAN),
                'thermal_width' => (int) ($all['pos.thermal_width'] ?? 80),
                'max_discount_percent' => (float) ($all['pos.max_discount_percent'] ?? 100),
                'receipt_footer' => $all['pos.receipt_footer'] ?? '',
            ],
            'tax' => [
                'enabled' => filter_var($all['tax.enabled'] ?? true, FILTER_VALIDATE_BOOLEAN),
                'inclusive' => filter_var($all['tax.inclusive'] ?? false, FILTER_VALIDATE_BOOLEAN),
            ],
        ];
    }
}
