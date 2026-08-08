<?php

namespace App\Http\Controllers\Api\V1\Store;

use App\Enums\ProductStatus;
use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Product;
use App\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ProductController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function index(Request $request): JsonResponse
    {
        $products = Product::query()
            ->with(['variants', 'mediaAssets'])
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get()
            ->map(fn (Product $product) => $this->serializeProduct($product));

        return response()->json(['products' => $products]);
    }

    public function store(Request $request): JsonResponse
    {
        $tenantId = $request->attributes->get('currentMembership')->tenant_id;
        $data = $this->validateProductPayload($request, $tenantId);

        if (isset($data['category_id'])) {
            $this->assertCategoryInTenant($data['category_id']);
        }

        $status = ProductStatus::from($data['status'] ?? ProductStatus::Draft->value);

        $product = DB::transaction(function () use ($data, $status, $request): Product {
            $product = Product::create([
                'category_id' => $data['category_id'] ?? null,
                'name' => $data['name'],
                'slug' => $data['slug'] ?? str($data['name'])->slug(),
                'description' => $data['description'] ?? null,
                'sort_order' => $data['sort_order'] ?? 0,
                'status' => $status,
            ]);

            if ($status === ProductStatus::Active) {
                $this->assertPublishable($product);
            }

            $this->audit->log(
                'product.created',
                Product::class,
                $product->id,
                null,
                $this->auditSnapshot($product),
                $request,
            );

            return $product;
        });

        return response()->json($this->serializeProduct($product->load(['variants', 'mediaAssets'])), 201);
    }

    public function show(Product $product): JsonResponse
    {
        return response()->json($this->serializeProduct($product->load(['variants', 'mediaAssets'])));
    }

    public function update(Request $request, Product $product): JsonResponse
    {
        $tenantId = $request->attributes->get('currentMembership')->tenant_id;
        $data = $this->validateProductPayload($request, $tenantId, $product);

        if (array_key_exists('category_id', $data) && $data['category_id'] !== null) {
            $this->assertCategoryInTenant($data['category_id']);
        }

        $before = $this->auditSnapshot($product);

        DB::transaction(function () use ($product, $data, $request, $before): void {
            $product->fill($data);

            if ($product->status === ProductStatus::Active) {
                $this->assertPublishable($product);
            }

            $product->save();

            $this->audit->log(
                'product.updated',
                Product::class,
                $product->id,
                $before,
                $this->auditSnapshot($product),
                $request,
            );
        });

        return response()->json($this->serializeProduct($product->load(['variants', 'mediaAssets'])));
    }

    /**
     * @return array<string, mixed>
     */
    private function validateProductPayload(Request $request, int $tenantId, ?Product $product = null): array
    {
        return $request->validate([
            'name' => [$product ? 'sometimes' : 'required', 'string', 'max:255'],
            'slug' => [
                'sometimes', 'string', 'max:255',
                Rule::unique('products', 'slug')->where('tenant_id', $tenantId)->ignore($product?->id),
            ],
            'description' => ['nullable', 'string'],
            'category_id' => ['nullable', 'integer'],
            'sort_order' => ['sometimes', 'integer', 'min:0'],
            'status' => ['sometimes', 'string', Rule::in(array_column(ProductStatus::cases(), 'value'))],
        ]);
    }

    private function assertCategoryInTenant(int $categoryId): void
    {
        if (! Category::query()->whereKey($categoryId)->exists()) {
            throw ValidationException::withMessages(['category_id' => ['Invalid category.']]);
        }
    }

    private function assertPublishable(Product $product): void
    {
        $product->loadMissing('variants');

        if (! $product->hasPublishableVariant()) {
            throw ValidationException::withMessages([
                'status' => ['Active products require at least one active variant with a valid price.'],
            ]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function auditSnapshot(Product $product): array
    {
        return $product->only(['name', 'slug', 'status', 'category_id', 'sort_order']);
    }

    /**
     * @return array<string, mixed>
     */
    public function serializeProduct(Product $product): array
    {
        return [
            'id' => $product->id,
            'category_id' => $product->category_id,
            'name' => $product->name,
            'slug' => $product->slug,
            'description' => $product->description,
            'status' => $product->status->value,
            'sort_order' => $product->sort_order,
            'variants' => $product->variants->map(fn ($variant) => [
                'id' => $variant->id,
                'sku' => $variant->sku,
                'name' => $variant->name,
                'price' => $variant->price,
                'compare_at_price' => $variant->compare_at_price,
                'stock_quantity' => $variant->stock_quantity,
                'status' => $variant->status,
                'sort_order' => $variant->sort_order,
            ])->values(),
            'media' => $product->mediaAssets->map(fn ($media) => [
                'id' => $media->id,
                'uuid' => $media->uuid,
                'original_name' => $media->original_name,
                'mime_type' => $media->mime_type,
                'size' => $media->size,
                'visibility' => $media->visibility,
                'status' => $media->status,
                'sort_order' => $media->pivot->sort_order,
            ])->values(),
            'created_at' => $product->created_at?->toIso8601String(),
            'updated_at' => $product->updated_at?->toIso8601String(),
        ];
    }
}
