<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AuditLogController extends Controller
{
    public function index(Request $request): Response
    {
        $query = AuditLog::query()
            ->with('user:id,name')
            ->when($request->query('search'), fn ($q, $search) => $q->where('action', 'like', "%{$search}%")->orWhere('module', 'like', "%{$search}%"))
            ->when($request->query('module'), fn ($q, $module) => $q->where('module', $module))
            ->when($request->query('user'), fn ($q, $user) => $q->where('user_id', $user))
            ->when($request->query('from'), fn ($q, $from) => $q->whereDate('created_at', '>=', $from))
            ->when($request->query('to'), fn ($q, $to) => $q->whereDate('created_at', '<=', $to));

        return Inertia::render('Audit/Index', [
            'logs' => $query->latest('created_at')->latest('id')->paginate(30)->withQueryString()->through(fn (AuditLog $log) => [
                'id' => $log->id,
                'user' => $log->user?->name ?? 'System',
                'action' => $log->action,
                'module' => $log->module,
                'auditable_type' => $log->auditable_type ? class_basename($log->auditable_type) : null,
                'auditable_id' => $log->auditable_id,
                'old_values' => $log->old_values,
                'new_values' => $log->new_values,
                'ip_address' => $log->ip_address,
                'created_at' => $log->created_at?->toIso8601String(),
            ]),
            'modules' => AuditLog::query()->distinct()->orderBy('module')->pluck('module'),
            'users' => User::query()->orderBy('name')->get(['id', 'name']),
            'filters' => [
                'search' => $request->query('search', ''),
                'module' => $request->query('module', ''),
                'user' => $request->query('user', ''),
                'from' => $request->query('from', ''),
                'to' => $request->query('to', ''),
            ],
        ]);
    }
}
