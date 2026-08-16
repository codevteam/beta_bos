<?php

namespace App\Http\Controllers\Api\V1\Store;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class CategoryController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function index(Request $request): JsonResponse
    {
        $tenantId = $request->attributes->get('currentMembership')->tenant_id;

        $categories = Category::query()
            ->where('tenant_id', $tenantId)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get()
            ->map(fn (Category $category) => $this->serializeCategory($category));

        return response()->json(['categories' => $categories]);
    }

    public function store(Request $request): JsonResponse
    {
        $tenantId = $request->attributes->get('currentMembership')->tenant_id;

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'slug' => [
                'nullable', 'string', 'max:255',
                Rule::unique('categories', 'slug')->where('tenant_id', $tenantId),
            ],
            'description' => ['nullable', 'string'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
            'status' => ['nullable', 'string', Rule::in(['active', 'draft', 'archived'])],
            'parent_id' => ['nullable', 'integer', 'exists:categories,id'],
        ]);

        $category = DB::transaction(function () use ($data, $request, $tenantId): Category {
            $parentId = $data['parent_id'] ?? null;
            $path = null;

            if ($parentId !== null) {
                $parent = Category::where('tenant_id', $tenantId)->findOrFail($parentId);
                $path = $parent->path.'/'.$parent->id;
            }

            $category = Category::create([
                'name' => $data['name'],
                'slug' => $data['slug'] ?? str($data['name'])->slug(),
                'description' => $data['description'] ?? null,
                'sort_order' => $data['sort_order'] ?? 0,
                'status' => $data['status'] ?? 'active',
                'tenant_id' => $tenantId,
                'parent_id' => $parentId,
                'path' => $path,
            ]);

            $this->audit->log(
                'category.created',
                Category::class,
                $category->id,
                null,
                $category->only(['name', 'slug', 'status', 'sort_order', 'parent_id', 'path']),
                $request,
            );

            return $category;
        });

        return response()->json($this->serializeCategory($category), 201);
    }

    public function show(Category $category): JsonResponse
    {
        return response()->json($this->serializeCategory($category));
    }

    public function update(Request $request, Category $category): JsonResponse
    {
        $tenantId = $request->attributes->get('currentMembership')->tenant_id;

        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:255'],
            'slug' => [
                'sometimes', 'string', 'max:255',
                Rule::unique('categories', 'slug')->where('tenant_id', $tenantId)->ignore($category->id),
            ],
            'description' => ['nullable', 'string'],
            'sort_order' => ['sometimes', 'integer', 'min:0'],
            'status' => ['sometimes', 'string', Rule::in(['active', 'draft', 'archived'])],
            'parent_id' => ['nullable', 'integer', 'exists:categories,id'],
        ]);

        $before = $category->only(['name', 'slug', 'status', 'sort_order', 'parent_id', 'path']);

        DB::transaction(function () use ($category, $data, $request, $tenantId, $before): void {
            $parentId = $data['parent_id'] ?? $category->parent_id;
            $path = $category->path;

            if ($parentId !== null && $parentId !== $category->parent_id) {
                $parent = Category::where('tenant_id', $tenantId)->findOrFail($parentId);
                $path = $parent->path.'/'.$parent->id;
            } elseif ($parentId === null) {
                $path = (string) $category->id;
            }

            $category->fill($data);
            $category->parent_id = $parentId;
            $category->path = $path;
            $category->save();

            $this->audit->log(
                'category.updated',
                Category::class,
                $category->id,
                $before,
                $category->only(['name', 'slug', 'status', 'sort_order', 'parent_id', 'path']),
                $request,
            );
        });

        return response()->json($this->serializeCategory($category));
    }

    public function destroy(Request $request, Category $category): JsonResponse
    {
        $tenantId = $request->attributes->get('currentMembership')->tenant_id;

        if ($category->tenant_id !== $tenantId) {
            return response()->json(['message' => 'Not found'], 404);
        }

        if ($category->products()->exists()) {
            return response()->json([
                'message' => 'Cannot delete category with products. Please delete or move products first.',
            ], 409);
        }

        if ($category->children()->exists()) {
            return response()->json([
                'message' => 'Cannot delete category with subcategories. Please delete or move subcategories first.',
            ], 409);
        }

        DB::transaction(function () use ($category, $request): void {
            $this->audit->log(
                'category.deleted',
                Category::class,
                $category->id,
                $category->only(['name', 'slug', 'status', 'sort_order']),
                null,
                $request,
            );

            $category->delete();
        });

        return response()->json(null, 204);
    }

    public function suggested(Request $request): JsonResponse
    {
        $tenantId = $request->attributes->get('currentMembership')->tenant_id;

        $suggested = Category::query()
            ->where('tenant_id', '!=', $tenantId)
            ->whereIn('name', function ($query) use ($tenantId) {
                $query->select('name')
                    ->from('categories')
                    ->where('tenant_id', '!=', $tenantId)
                    ->groupBy('name')
                    ->havingRaw('COUNT(*) = 1');
            })
            ->orderBy('name')
            ->get(['id', 'name', 'slug', 'tenant_id'])
            ->map(fn (Category $category) => [
                'id' => $category->id,
                'name' => $category->name,
                'slug' => $category->slug,
                'source_tenant_id' => $category->tenant_id,
            ]);

        return response()->json(['suggested' => $suggested]);
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeCategory(Category $category): array
    {
        return [
            'id' => $category->id,
            'name' => $category->name,
            'slug' => $category->slug,
            'description' => $category->description,
            'sort_order' => $category->sort_order,
            'status' => $category->status,
            'parent_id' => $category->parent_id,
            'path' => $category->path,
            'depth' => $category->depth,
            'created_at' => $category->created_at?->toIso8601String(),
            'updated_at' => $category->updated_at?->toIso8601String(),
        ];
    }
}
