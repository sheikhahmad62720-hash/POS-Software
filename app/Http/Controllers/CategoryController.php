<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Services\AuditService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class CategoryController extends Controller
{
    public function index(Request $request): Response
    {
        $query = Category::query()
            ->withCount('products')
            ->when($request->query('search'), fn ($q, $search) => $q->where('name', 'like', "%{$search}%"));

        return Inertia::render('Catalogue/Categories', [
            'categories' => $query->orderBy('name')->paginate(20)->withQueryString()->through(fn (Category $category) => [
                'id' => $category->id,
                'name' => $category->name,
                'slug' => $category->slug,
                'description' => $category->description,
                'products_count' => $category->products_count,
                'is_active' => $category->is_active,
                'created_at' => $category->created_at?->toIso8601String(),
            ]),
            'filters' => ['search' => $request->query('search', '')],
            'canCreate' => $request->user()->hasPermission('categories.create'),
            'canEdit' => $request->user()->hasPermission('categories.edit'),
            'canDelete' => $request->user()->hasPermission('categories.delete'),
        ]);
    }

    public function store(Request $request, AuditService $audit)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120', Rule::unique('categories', 'name')],
            'description' => ['nullable', 'string', 'max:500'],
            'is_active' => ['boolean'],
        ]);

        $category = Category::query()->create($data);
        $audit->log('category.created', 'categories', $category, [], $data);

        return back()->with('success', 'Category created.');
    }

    public function update(Request $request, Category $category, AuditService $audit)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120', Rule::unique('categories', 'name')->ignore($category->id)],
            'description' => ['nullable', 'string', 'max:500'],
            'is_active' => ['boolean'],
        ]);

        $old = $category->only(['name', 'description', 'is_active']);
        $category->update($data);
        $audit->log('category.updated', 'categories', $category, $old, $data);

        return back()->with('success', 'Category updated.');
    }

    public function toggle(Category $category, AuditService $audit)
    {
        $category->update(['is_active' => ! $category->is_active]);
        $audit->log('category.toggled', 'categories', $category, [], ['is_active' => $category->is_active]);

        return back()->with('success', 'Category status updated.');
    }

    public function destroy(Category $category, AuditService $audit)
    {
        if ($category->products()->exists()) {
            return back()->with('error', 'Move or delete the products in this category first.');
        }

        $audit->log('category.deleted', 'categories', $category, $category->only(['name']));
        $category->delete();

        return back()->with('success', 'Category deleted.');
    }
}
