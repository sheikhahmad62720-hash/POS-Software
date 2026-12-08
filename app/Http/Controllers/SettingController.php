<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateSettingsRequest;
use App\Models\PaymentMethod;
use App\Models\Setting;
use App\Services\AuditService;
use App\Services\SettingService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class SettingController extends Controller
{
    public function index(Request $request, SettingService $settings): Response
    {
        $grouped = Setting::query()
            ->orderBy('group_name')
            ->orderBy('id')
            ->get()
            ->groupBy('group_name')
            ->map(fn ($items, $group) => [
                'group' => $group,
                'items' => $items->map(fn (Setting $setting) => [
                    'key' => $setting->key,
                    'value' => $setting->castedValue(),
                    'type' => $setting->type,
                    'label' => $setting->label,
                ])->values(),
            ])
            ->values();

        return Inertia::render('Settings/Index', [
            'groups' => $grouped,
            'paymentMethods' => PaymentMethod::query()->orderBy('sort_order')->orderBy('name')->get(),
            'canManagePaymentMethods' => $request->user()->hasPermission('payment_methods.manage'),
            'logoUrl' => ! empty($settings->get('business.logo_path'))
                ? Storage::disk('public')->url($settings->get('business.logo_path'))
                : null,
        ]);
    }

    public function update(UpdateSettingsRequest $request, SettingService $settings, AuditService $audit)
    {
        $data = $request->validated();

        $booleanKeys = [
            'pos.credit_enabled',
            'tax.enabled',
            'tax.inclusive',
            'inventory.allow_negative_stock',
        ];

        foreach ($booleanKeys as $key) {
            $data[$key] = $request->boolean($key);
        }

        $old = collect($data)->mapWithKeys(fn ($value, $key) => [$key => $settings->get($key)])->all();

        $settings->setMany(collect($data)->except(['appearance.brand_color'])->all());

        $audit->log('settings.updated', 'settings', null, $old, $data);

        return back()->with('success', 'Settings saved.');
    }

    public function uploadLogo(Request $request, SettingService $settings, AuditService $audit)
    {
        $request->validate([
            'logo' => ['required', 'image', 'max:2048'],
        ]);

        $old = $settings->get('business.logo_path');

        $path = $request->file('logo')->store('branding', 'public');

        if ($old) {
            Storage::disk('public')->delete($old);
        }

        $settings->set('business.logo_path', $path);
        $audit->log('settings.logo_updated', 'settings', null, ['business.logo_path' => $old], ['business.logo_path' => $path]);

        return back()->with('success', 'Logo updated.');
    }

    public function storePaymentMethod(Request $request, AuditService $audit)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'code' => ['required', 'string', 'max:40', Rule::unique('payment_methods', 'code')],
            'type' => ['required', Rule::in(['cash', 'card', 'mobile', 'bank', 'other'])],
            'is_cash' => ['boolean'],
            'requires_reference' => ['boolean'],
            'is_active' => ['boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
        ]);

        $method = PaymentMethod::query()->create($data);
        $audit->log('payment_method.created', 'settings', $method, [], $method->only(['name', 'code', 'type']));

        return back()->with('success', 'Payment method added.');
    }

    public function updatePaymentMethod(Request $request, PaymentMethod $paymentMethod, AuditService $audit)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'code' => ['required', 'string', 'max:40', Rule::unique('payment_methods', 'code')->ignore($paymentMethod->id)],
            'type' => ['required', Rule::in(['cash', 'card', 'mobile', 'bank', 'other'])],
            'is_cash' => ['boolean'],
            'requires_reference' => ['boolean'],
            'is_active' => ['boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
        ]);

        $old = $paymentMethod->only(['name', 'code', 'type', 'is_cash', 'requires_reference', 'is_active']);
        $paymentMethod->update($data);
        $audit->log('payment_method.updated', 'settings', $paymentMethod, $old, $data);

        return back()->with('success', 'Payment method updated.');
    }

    public function destroyPaymentMethod(PaymentMethod $paymentMethod, AuditService $audit)
    {
        $inUse = DB::table('sale_payments')->where('payment_method_id', $paymentMethod->id)->exists()
            || DB::table('purchase_payments')->where('payment_method_id', $paymentMethod->id)->exists()
            || DB::table('customer_payments')->where('payment_method_id', $paymentMethod->id)->exists()
            || DB::table('expenses')->where('payment_method_id', $paymentMethod->id)->exists()
            || DB::table('sale_returns')->where('refund_method_id', $paymentMethod->id)->exists();

        if ($inUse) {
            return back()->with('error', 'This payment method is used by existing transactions. Deactivate it instead.');
        }

        $audit->log('payment_method.deleted', 'settings', $paymentMethod, $paymentMethod->only(['name', 'code']));
        $paymentMethod->delete();

        return back()->with('success', 'Payment method deleted.');
    }
}
