<?php

namespace App\Http\Controllers\Api\V1\Store;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ProductVariantController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function store(Request $request, Product $product): JsonResponse
    {
        $tenantId = $request->attributes->get('currentMembership')->tenant_id;
        $data = $this->validateVariantPayload($request, $tenantId);

        $variant = DB::transaction(function () use ($product, $data, $request): ProductVariant {
            $variant = $product->variants()->create($data);
            $this->assertValidActiveVariant($variant);

            $this->audit->log(
                'product_variant.created',
                ProductVariant::class,
                $variant->id,
                null,
                $this->auditSnapshot($variant),
                $request,
            );

            return $variant;
        });

        return response()->json($this->serializeVariant($variant), 201);
    }

    public function update(Request $request, Product $product, ProductVariant $variant): JsonResponse
    {
        if ((int) $variant->product_id !== (int) $product->id) {
            abort(404);
        }

        $tenantId = $request->attributes->get('currentMembership')->tenant_id;
        $data = $this->validateVariantPayload($request, $tenantId, $variant);

        if (array_key_exists('stock_quantity', $data)) {
            $this->assertCanChangeStock($request);
        }

        $before = $this->auditSnapshot($variant);

        DB::transaction(function () use ($variant, $data, $request, $before): void {
            $variant->fill($data);
            $this->assertValidActiveVariant($variant);
            $variant->save();

            $event = array_key_exists('stock_quantity', $data)
                ? 'product_variant.stock_updated'
                : (array_key_exists('price', $data) ? 'product_variant.price_updated' : 'product_variant.updated');

            $this->audit->log(
                $event,
                ProductVariant::class,
                $variant->id,
                $before,
                $this->auditSnapshot($variant),
                $request,
            );
        });

        return response()->json($this->serializeVariant($variant));
    }

    public function destroy(Request $request, Product $product, ProductVariant $variant): JsonResponse
    {
        if ((int) $variant->product_id !== (int) $product->id) {
            abort(404);
        }

        $before = $this->auditSnapshot($variant);

        DB::transaction(function () use ($variant, $request, $before): void {
            $variant->delete();

            $this->audit->log(
                'product_variant.deleted',
                ProductVariant::class,
                $variant->id,
                $before,
                null,
                $request,
            );
        });

        return response()->json(['status' => 'deleted']);
    }

    /**
     * @return array<string, mixed>
     */
    private function validateVariantPayload(Request $request, int $tenantId, ?ProductVariant $variant = null): array
    {
        return $request->validate([
            'sku' => [
                $variant ? 'sometimes' : 'required', 'string', 'max:255',
                Rule::unique('product_variants', 'sku')->where('tenant_id', $tenantId)->ignore($variant?->id),
            ],
            'name' => ['nullable', 'string', 'max:255'],
            'price' => [$variant ? 'sometimes' : 'required', 'integer', 'min:0'],
            'compare_at_price' => ['nullable', 'integer', 'min:0'],
            'stock_quantity' => ['sometimes', 'integer'],
            'status' => ['sometimes', 'string', Rule::in(['active', 'draft', 'archived'])],
            'sort_order' => ['sometimes', 'integer', 'min:0'],
        ]);
    }

    private function assertCanChangeStock(Request $request): void
    {
        $membership = $request->attributes->get('currentMembership');
        if (! in_array($membership->role->value, ['tenant_owner', 'store_manager'], true)) {
            abort(403);
        }
    }

    private function assertValidActiveVariant(ProductVariant $variant): void
    {
        if ($variant->status === 'active' && $variant->price <= 0) {
            throw ValidationException::withMessages([
                'price' => ['Active variants require a price greater than zero.'],
            ]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function auditSnapshot(ProductVariant $variant): array
    {
        return $variant->only(['sku', 'name', 'price', 'compare_at_price', 'stock_quantity', 'status', 'sort_order']);
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeVariant(ProductVariant $variant): array
    {
        return [
            'id' => $variant->id,
            'product_id' => $variant->product_id,
            'sku' => $variant->sku,
            'name' => $variant->name,
            'price' => $variant->price,
            'compare_at_price' => $variant->compare_at_price,
            'stock_quantity' => $variant->stock_quantity,
            'status' => $variant->status,
            'sort_order' => $variant->sort_order,
            'created_at' => $variant->created_at?->toIso8601String(),
            'updated_at' => $variant->updated_at?->toIso8601String(),
        ];
    }
}
