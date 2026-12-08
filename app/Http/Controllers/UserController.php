<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreUserRequest;
use App\Http\Requests\UpdateUserRequest;
use App\Models\Role;
use App\Models\User;
use App\Services\AuditService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class UserController extends Controller
{
    public function index(Request $request): Response
    {
        $query = User::query()
            ->with('role:id,name,slug')
            ->when($request->query('search'), function ($q, $search) {
                $q->where(function ($inner) use ($search) {
                    $inner->where('name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%")
                        ->orWhere('phone', 'like', "%{$search}%");
                });
            })
            ->when($request->query('role'), fn ($q, $role) => $q->where('role_id', $role))
            ->when($request->query('status') === 'inactive', fn ($q) => $q->where('is_active', false));

        return Inertia::render('Users/Index', [
            'users' => $query->orderBy('name')->paginate(20)->withQueryString()->through(fn (User $user) => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'phone' => $user->phone,
                'role' => $user->role?->name,
                'is_active' => $user->is_active,
                'last_login_at' => $user->last_login_at?->toIso8601String(),
            ]),
            'roles' => Role::query()->orderBy('name')->get(['id', 'name', 'slug']),
            'filters' => [
                'search' => $request->query('search', ''),
                'role' => $request->query('role', ''),
                'status' => $request->query('status', ''),
            ],
            'canManage' => $request->user()->hasPermission('users.manage'),
        ]);
    }

    public function store(StoreUserRequest $request, AuditService $audit)
    {
        $this->guardRole($request, (int) $request->input('role_id'));

        $user = User::query()->create($request->validated());
        $audit->log('user.created', 'users', $user, [], $user->only(['name', 'email', 'role_id', 'is_active']));

        return back()->with('success', 'User created.');
    }

    public function edit(Request $request, User $user): Response
    {
        return Inertia::render('Users/Form', [
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'phone' => $user->phone,
                'role_id' => $user->role_id,
                'is_active' => $user->is_active,
            ],
            'roles' => Role::query()->orderBy('name')->get(['id', 'name', 'slug']),
        ]);
    }

    public function update(UpdateUserRequest $request, User $user, AuditService $audit)
    {
        $this->guardRole($request, (int) $request->input('role_id'));

        if ($user->id === $request->user()->id && ! $request->boolean('is_active', true)) {
            throw ValidationException::withMessages(['is_active' => 'You cannot deactivate your own account.']);
        }

        $old = $user->only(['name', 'email', 'phone', 'role_id', 'is_active']);
        $user->update($request->validated());
        $audit->log('user.updated', 'users', $user, $old, $user->only(['name', 'email', 'role_id', 'is_active']));

        return redirect()->route('users.index')->with('success', 'User updated.');
    }

    public function toggle(Request $request, User $user, AuditService $audit)
    {
        if ($user->id === $request->user()->id) {
            return back()->with('error', 'You cannot change the status of your own account.');
        }

        if ($user->isSuperAdmin() && $user->is_active && User::query()->whereHas('role', fn ($q) => $q->where('slug', Role::SUPER_ADMIN))->where('is_active', true)->count() <= 1) {
            return back()->with('error', 'At least one active Super Admin is required.');
        }

        $user->update(['is_active' => ! $user->is_active]);
        $audit->log('user.toggled', 'users', $user, [], ['is_active' => $user->is_active]);

        return back()->with('success', 'User status updated.');
    }

    public function resetPassword(Request $request, User $user, AuditService $audit)
    {
        $data = $request->validate([
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        $user->update(['password' => $data['password']]);
        $audit->log('user.password_reset', 'users', $user);

        return back()->with('success', 'Password reset successfully.');
    }

    private function guardRole(Request $request, int $roleId): void
    {
        $targetRole = Role::query()->find($roleId);

        if (! $targetRole) {
            throw ValidationException::withMessages(['role_id' => 'Selected role was not found.']);
        }

        if ($targetRole->slug === Role::SUPER_ADMIN && ! $request->user()->isSuperAdmin()) {
            throw ValidationException::withMessages(['role_id' => 'Only a Super Admin can assign the Super Admin role.']);
        }
    }
}
