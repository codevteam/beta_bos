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

        $query = Product::query()
            ->where('tenant_id', $tenant->id)
            ->where('status', ProductStatus::Active->value)
            ->whereHas('variants', function ($query): void {
                $query->where('status', 'active')->where('price', '>', 0);
            });

        // Category filter
        if ($request->filled('category')) {
            $category = Category::query()
                ->where('tenant_id', $tenant->id)
                ->where('slug', $request->input('category'))
                ->where('status', 'active')
                ->first();

            if ($category) {
                $query->where('category_id', $category->id);
            }
        }

        // Search
        if ($request->filled('search')) {
            $search = $request->input('search');
            $query->where(function ($q) use ($search): void {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%");
            });
        }

        $paginator = $query
            ->with(['variants' => function ($query): void {
                $query->where('status', 'active')->where('price', '>', 0);
            }, 'mediaAssets' => function ($query): void {
                $query->where('visibility', 'public');
            }])
            ->orderBy('sort_order')
            ->orderBy('name')
            ->paginate($request->integer('per_page', 12))
            ->appends($request->query());

        return response()->json([
            'products' => collect($paginator->items())->map(fn (Product $product) => $this->serializeProduct($product))->values(),
            'pagination' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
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
                'description' => $category->description,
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
                'preview_url' => url('/api/v1/media/'.$media->id),
            ])->values(),
        ];
    }
}
