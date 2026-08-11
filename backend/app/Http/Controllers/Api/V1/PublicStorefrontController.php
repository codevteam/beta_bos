<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\ProductStatus;
use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Product;
use App\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PublicStorefrontController extends Controller
{
    public function __construct(private readonly TenantContext $context) {}

    public function products(Request $request): JsonResponse
    {
        if (! $this->context->hasTenant()) {
            abort(404);
        }

        $tenant = $this->context->tenant();

        $products = Product::query()
            ->where('tenant_id', $tenant->id)
            ->where('status', ProductStatus::Active->value)
            ->whereHas('variants', function ($query): void {
                $query->where('status', 'active')->where('price', '>', 0);
            })
            ->with(['variants' => function ($query): void {
                $query->where('status', 'active')->where('price', '>', 0);
            }, 'mediaAssets' => function ($query): void {
                $query->where('visibility', 'public');
            }])
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get()
            ->map(fn (Product $product) => $this->serializeProduct($product));

        return response()->json(['products' => $products]);
    }

    public function categories(Request $request): JsonResponse
    {
        if (! $this->context->hasTenant()) {
            abort(404);
        }

        $tenant = $this->context->tenant();

        $categories = Category::query()
            ->where('tenant_id', $tenant->id)
            ->where('status', 'active')
            ->with(['products' => function ($query): void {
                $query->where('status', ProductStatus::Active->value)
                    ->whereHas('variants', function ($sub): void {
                        $sub->where('status', 'active')->where('price', '>', 0);
                    });
            }])
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get()
            ->map(fn (Category $category) => [
                'id' => $category->id,
                'name' => $category->name,
                'slug' => $category->slug,
                'products' => $category->products->map(fn (Product $product) => $this->serializeProduct($product))->values(),
            ]);

        return response()->json(['categories' => $categories]);
    }

    public function product(Product $product): JsonResponse
    {
        if (! $this->context->hasTenant() || $product->tenant_id !== $this->context->id()) {
            abort(404);
        }

        if ($product->status !== ProductStatus::Active) {
            abort(404);
        }

        return response()->json($this->serializeProduct($product->load(['variants', 'mediaAssets'])));
    }

    private function serializeProduct(Product $product): array
    {
        $visibleVariants = $product->variants
            ->filter(fn ($variant) => $variant->status === 'active' && $variant->price > 0)
            ->values();

        $visibleMedia = $product->mediaAssets
            ->filter(fn ($media) => $media->visibility === 'public')
            ->values();

        return [
            'id' => $product->id,
            'category_id' => $product->category_id,
            'name' => $product->name,
            'slug' => $product->slug,
            'description' => $product->description,
            'status' => $product->status->value,
            'variants' => $visibleVariants->map(fn ($variant) => [
                'id' => $variant->id,
                'sku' => $variant->sku,
                'name' => $variant->name,
                'price' => $variant->price,
                'stock_quantity' => $variant->stock_quantity,
                'status' => $variant->status,
            ])->values(),
            'media' => $visibleMedia->map(fn ($media) => [
                'id' => $media->id,
                'original_name' => $media->original_name,
                'mime_type' => $media->mime_type,
                'visibility' => $media->visibility,
            ])->values(),
        ];
    }
}
