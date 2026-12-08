<?php

namespace App\Http\Controllers;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\AuditService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class PermissionController extends Controller
{
    public function index(Request $request): Response
    {
        $permissions = Permission::query()->orderBy('module')->orderBy('name')->get();

        $roles = Role::query()
            ->with('permissions:id,slug')
            ->orderByRaw("CASE slug WHEN 'super_admin' THEN 0 WHEN 'manager' THEN 1 ELSE 2 END")
            ->get()
            ->map(fn (Role $role) => [
                'id' => $role->id,
                'name' => $role->name,
                'slug' => $role->slug,
                'is_system' => $role->is_system,
                'permissions' => $role->permissions->pluck('slug')->all(),
            ]);

        $users = User::query()
            ->with(['role:id,name', 'permissionOverrides:id,slug'])
            ->orderBy('name')
            ->limit(300)
            ->get()
            ->map(fn (User $user) => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->role?->name,
                'role_slug' => $user->role?->slug,
                'overrides' => $user->permissionOverrides->mapWithKeys(fn (Permission $permission) => [
                    $permission->slug => $permission->pivot->effect,
                ])->all(),
            ]);

        return Inertia::render('Permissions/Index', [
            'permissions' => $permissions->groupBy('module')->map(fn ($items, $module) => [
                'module' => $module,
                'items' => $items->map(fn (Permission $permission) => [
                    'id' => $permission->id,
                    'slug' => $permission->slug,
                    'name' => $permission->name,
                ])->values(),
            ])->values(),
            'roles' => $roles,
            'users' => $users,
            'canManage' => $request->user()->hasPermission('permissions.manage'),
        ]);
    }

    public function updateRole(Request $request, Role $role, AuditService $audit)
    {
        if ($role->slug === Role::SUPER_ADMIN) {
            return back()->with('error', 'Super Admin permissions cannot be restricted.');
        }

        $data = $request->validate([
            'permissions' => ['array'],
            'permissions.*' => ['string', Rule::exists('permissions', 'slug')],
        ]);

        $ids = Permission::query()->whereIn('slug', $data['permissions'] ?? [])->pluck('id');
        $old = $role->permissions()->pluck('slug')->all();
        $role->permissions()->sync($ids);
        $audit->log('role.permissions_updated', 'permissions', $role, ['permissions' => $old], ['permissions' => $data['permissions'] ?? []]);

        return back()->with('success', "Permissions updated for {$role->name}.");
    }

    public function updateUser(Request $request, User $user, AuditService $audit)
    {
        if ($user->isSuperAdmin()) {
            return back()->with('error', 'Super Admin access cannot be overridden.');
        }

        $data = $request->validate([
            'allow' => ['array'],
            'allow.*' => ['string', Rule::exists('permissions', 'slug')],
            'deny' => ['array'],
            'deny.*' => ['string', Rule::exists('permissions', 'slug')],
        ]);

        $allow = array_values(array_diff($data['allow'] ?? [], $data['deny'] ?? []));
        $deny = $data['deny'] ?? [];

        $map = Permission::query()
            ->whereIn('slug', array_merge($allow, $deny))
            ->get()
            ->mapWithKeys(fn (Permission $permission) => [
                $permission->id => ['effect' => in_array($permission->slug, $deny, true) ? 'deny' : 'allow'],
            ])
            ->all();

        $old = $user->permissionOverrides()->get()->mapWithKeys(fn (Permission $permission) => [
            $permission->slug => $permission->pivot->effect,
        ])->all();

        $user->permissionOverrides()->sync($map);
        $user->forgetPermissionCache();

        $audit->log('user.permissions_updated', 'permissions', $user, $old, ['allow' => $allow, 'deny' => $deny]);

        return back()->with('success', "Permission overrides updated for {$user->name}.");
    }
}
