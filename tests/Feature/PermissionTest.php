<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use Tests\TestCase;

class PermissionTest extends TestCase
{
    public function test_cashier_cannot_access_user_management(): void
    {
        $this->seedBase();
        $cashier = $this->makeUser(Role::CASHIER);

        $this->actingAs($cashier)
            ->get(route('users.index'))
            ->assertForbidden();
    }

    public function test_super_admin_bypasses_permission_checks(): void
    {
        $this->seedBase();
        $admin = $this->makeUser(Role::SUPER_ADMIN);

        $this->actingAs($admin)
            ->get(route('users.index'))
            ->assertOk();
    }

    public function test_manager_without_permission_is_denied_and_with_permission_is_allowed(): void
    {
        $this->seedBase();
        $manager = $this->makeUser(Role::MANAGER);

        // managers don't have users.view by default
        $this->actingAs($manager)
            ->get(route('users.index'))
            ->assertForbidden();

        $permission = Permission::query()->where('slug', 'users.view')->firstOrFail();
        $manager->permissionOverrides()->syncWithoutDetaching([$permission->id => ['effect' => 'allow']]);
        $manager->forgetPermissionCache();

        $this->actingAs($manager)
            ->get(route('users.index'))
            ->assertOk();
    }

    public function test_deny_override_blocks_role_permission(): void
    {
        $this->seedBase();
        $manager = $this->makeUser(Role::MANAGER);

        // managers have products.view by default
        $this->actingAs($manager)->get(route('products.index'))->assertOk();

        $permission = Permission::query()->where('slug', 'products.view')->firstOrFail();
        $manager->permissionOverrides()->syncWithoutDetaching([$permission->id => ['effect' => 'deny']]);
        $manager->forgetPermissionCache();

        $this->actingAs($manager)
            ->get(route('products.index'))
            ->assertForbidden();
    }

    public function test_expense_export_requires_expenses_view_in_addition_to_reports_export(): void
    {
        $this->seedBase();
        $manager = $this->makeUser(Role::MANAGER);

        // Manager has reports.export by default but also has expenses.view by default.
        // Confirm authorized manager can export expenses.
        $this->actingAs($manager)
            ->get(route('reports.export', ['type' => 'expenses']))
            ->assertOk();

        // Remove expenses.view via deny override: should get 403.
        $expensesView = Permission::query()->where('slug', 'expenses.view')->firstOrFail();
        $manager->permissionOverrides()->syncWithoutDetaching([$expensesView->id => ['effect' => 'deny']]);
        $manager->forgetPermissionCache();

        $this->actingAs($manager)
            ->get(route('reports.export', ['type' => 'expenses']))
            ->assertForbidden();

        // reports.export without reports.export permission is denied by middleware.
        $cashier = $this->makeUser(Role::CASHIER);
        $this->actingAs($cashier)
            ->get(route('reports.export', ['type' => 'expenses']))
            ->assertForbidden();
    }

    public function test_non_expense_exports_still_work_for_authorized_report_exporter(): void
    {
        $this->seedBase();
        $manager = $this->makeUser(Role::MANAGER);

        // Deny expenses.view but allow reports.export: non-expense exports should still work.
        $expensesView = Permission::query()->where('slug', 'expenses.view')->firstOrFail();
        $manager->permissionOverrides()->syncWithoutDetaching([$expensesView->id => ['effect' => 'deny']]);
        $manager->forgetPermissionCache();

        $this->actingAs($manager)
            ->get(route('reports.export', ['type' => 'sales']))
            ->assertOk();
    }
}
