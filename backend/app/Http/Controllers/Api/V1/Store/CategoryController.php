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
        $categories = Category::query()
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
        ]);

        $category = DB::transaction(function () use ($data, $request): Category {
            $category = Category::create([
                'name' => $data['name'],
                'slug' => $data['slug'] ?? str($data['name'])->slug(),
                'description' => $data['description'] ?? null,
                'sort_order' => $data['sort_order'] ?? 0,
                'status' => $data['status'] ?? 'active',
            ]);

            $this->audit->log(
                'category.created',
                Category::class,
                $category->id,
                null,
                $category->only(['name', 'slug', 'status', 'sort_order']),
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
        ]);

        $before = $category->only(['name', 'slug', 'status', 'sort_order']);

        DB::transaction(function () use ($category, $data, $request, $before): void {
            $category->fill($data);
            $category->save();

            $this->audit->log(
                'category.updated',
                Category::class,
                $category->id,
                $before,
                $category->only(['name', 'slug', 'status', 'sort_order']),
                $request,
            );
        });

        return response()->json($this->serializeCategory($category));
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
            'created_at' => $category->created_at?->toIso8601String(),
            'updated_at' => $category->updated_at?->toIso8601String(),
        ];
    }
}
