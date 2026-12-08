<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreUnitRequest;
use App\Models\Unit;
use App\Services\AuditService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class UnitController extends Controller
{
    public function index(Request $request): Response
    {
        $query = Unit::query()
            ->with('baseUnit:id,name')
            ->withCount('products')
            ->when($request->query('search'), fn ($q, $search) => $q->where('name', 'like', "%{$search}%")->orWhere('short_name', 'like', "%{$search}%"));

        return Inertia::render('Catalogue/Units', [
            'units' => $query->orderBy('name')->paginate(20)->withQueryString()->through(fn (Unit $unit) => [
                'id' => $unit->id,
                'name' => $unit->name,
                'short_name' => $unit->short_name,
                'base_unit' => $unit->baseUnit?->name,
                'base_unit_id' => $unit->base_unit_id,
                'conversion_factor' => (float) $unit->conversion_factor,
                'products_count' => $unit->products_count,
                'is_active' => $unit->is_active,
            ]),
            'allUnits' => Unit::query()->orderBy('name')->get(['id', 'name', 'short_name']),
            'filters' => ['search' => $request->query('search', '')],
            'canManage' => $request->user()->hasPermission('units.manage'),
        ]);
    }

    public function store(StoreUnitRequest $request, AuditService $audit)
    {
        $unit = Unit::query()->create($request->validated());
        $audit->log('unit.created', 'units', $unit, [], $request->validated());

        return back()->with('success', 'Unit created.');
    }

    public function update(StoreUnitRequest $request, Unit $unit, AuditService $audit)
    {
        $old = $unit->only(['name', 'short_name', 'conversion_factor', 'base_unit_id', 'is_active']);
        $unit->update($request->validated());
        $audit->log('unit.updated', 'units', $unit, $old, $request->validated());

        return back()->with('success', 'Unit updated.');
    }

    public function destroy(Unit $unit, AuditService $audit)
    {
        if ($unit->products()->exists()) {
            return back()->with('error', 'This unit is used by products and cannot be deleted.');
        }

        $audit->log('unit.deleted', 'units', $unit, $unit->only(['name']));
        $unit->delete();

        return back()->with('success', 'Unit deleted.');
    }
}
