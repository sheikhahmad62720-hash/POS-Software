<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class RolePermissionSeeder extends Seeder
{
    /**
     * Canonical permission catalog: module => [slug => label].
     */
    public static function catalog(): array
    {
        return [
            'dashboard' => [
                'dashboard.view' => 'View dashboard',
            ],
            'pos' => [
                'pos.access' => 'Access POS terminal',
                'pos.discount' => 'Apply discounts in POS',
                'pos.credit_sales' => 'Sell on customer credit',
            ],
            'products' => [
                'products.view' => 'View products',
                'products.create' => 'Create products',
                'products.edit' => 'Edit products',
                'products.delete' => 'Delete products',
                'products.import' => 'Import / export products',
                'products.cost_view' => 'View product cost prices',
            ],
            'categories' => [
                'categories.view' => 'View categories',
                'categories.create' => 'Create categories',
                'categories.edit' => 'Edit categories',
                'categories.delete' => 'Delete categories',
            ],
            'units' => [
                'units.view' => 'View units',
                'units.manage' => 'Manage units',
            ],
            'inventory' => [
                'inventory.view' => 'View inventory',
                'inventory.adjust' => 'Adjust stock',
            ],
            'purchases' => [
                'purchases.view' => 'View purchases',
                'purchases.create' => 'Create purchases',
                'purchases.edit' => 'Edit draft purchases',
                'purchases.receive' => 'Receive purchases',
                'purchases.cancel' => 'Cancel purchases',
                'purchases.pay' => 'Record supplier payments',
                'purchases.return' => 'Process purchase returns',
            ],
            'suppliers' => [
                'suppliers.view' => 'View suppliers',
                'suppliers.manage' => 'Manage suppliers',
            ],
            'customers' => [
                'customers.view' => 'View customers',
                'customers.manage' => 'Manage customers',
                'customers.payments' => 'Record customer payments',
            ],
            'sales' => [
                'sales.view' => 'View all sales',
                'sales.view_own' => 'View own sales',
                'sales.return' => 'Process sales returns',
                'sales.void' => 'Void sales',
                'sales.reprint' => 'Reprint receipts',
            ],
            'expenses' => [
                'expenses.view' => 'View expenses',
                'expenses.manage' => 'Manage expenses',
                'expenses.delete' => 'Delete expenses',
            ],
            'shifts' => [
                'shifts.open' => 'Open cash shift',
                'shifts.close' => 'Close cash shift',
                'shifts.view' => 'View own shifts',
                'shifts.payout' => 'Record cash payouts from shift',
                'shifts.manage' => 'View and manage all shifts',
            ],
            'reports' => [
                'reports.view' => 'View reports',
                'reports.export' => 'Export reports',
                'reports.profit' => 'View profit reports',
            ],
            'users' => [
                'users.view' => 'View users',
                'users.manage' => 'Manage users',
            ],
            'permissions' => [
                'permissions.manage' => 'Manage role and user permissions',
            ],
            'settings' => [
                'settings.manage' => 'Manage application settings',
            ],
            'payment_methods' => [
                'payment_methods.manage' => 'Manage payment methods',
            ],
            'audit' => [
                'audit.view' => 'View audit logs',
            ],
        ];
    }

    public function run(): void
    {
        $now = now();

        foreach (self::catalog() as $module => $permissions) {
            foreach ($permissions as $slug => $label) {
                Permission::query()->updateOrCreate(
                    ['slug' => $slug],
                    ['module' => $module, 'name' => $label, 'description' => null, 'updated_at' => $now, 'created_at' => $now]
                );
            }
        }

        $roles = [
            ['name' => 'Super Admin', 'slug' => Role::SUPER_ADMIN, 'description' => 'Unrestricted access to every module.', 'is_system' => true],
            ['name' => 'Manager', 'slug' => Role::MANAGER, 'description' => 'Configurable operational access.', 'is_system' => true],
            ['name' => 'Cashier', 'slug' => Role::CASHIER, 'description' => 'POS and shift operations.', 'is_system' => true],
        ];

        foreach ($roles as $role) {
            Role::query()->updateOrCreate(['slug' => $role['slug']], $role);
        }

        $allPermissionIds = Permission::query()->pluck('id');
        Role::query()->where('slug', Role::SUPER_ADMIN)->first()
            ?->permissions()->sync($allPermissionIds);

        $managerDefaults = [
            'dashboard.view',
            'products.view', 'products.create', 'products.edit', 'products.import', 'products.cost_view',
            'categories.view', 'categories.create', 'categories.edit',
            'units.view',
            'inventory.view', 'inventory.adjust',
            'purchases.view', 'purchases.create', 'purchases.edit', 'purchases.receive', 'purchases.cancel', 'purchases.pay', 'purchases.return',
            'suppliers.view', 'suppliers.manage',
            'customers.view', 'customers.manage', 'customers.payments',
            'sales.view', 'sales.return', 'sales.reprint',
            'expenses.view', 'expenses.manage',
            'shifts.manage', 'shifts.payout',
            'reports.view', 'reports.export',
        ];

        $cashierDefaults = [
            'dashboard.view',
            'pos.access',
            'sales.view_own', 'sales.reprint',
            'shifts.open', 'shifts.close', 'shifts.view',
        ];

        $this->syncRoleBySlugs(Role::MANAGER, $managerDefaults);
        $this->syncRoleBySlugs(Role::CASHIER, $cashierDefaults);
    }

    private function syncRoleBySlugs(string $roleSlug, array $permissionSlugs): void
    {
        $role = Role::query()->where('slug', $roleSlug)->first();

        if (! $role) {
            return;
        }

        $ids = Permission::query()->whereIn('slug', $permissionSlugs)->pluck('id');
        $role->permissions()->sync($ids);
    }
}
