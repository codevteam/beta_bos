<?php

namespace App\Http\Controllers;

use App\Enums\ProductStatus;
use App\Models\Category;
use App\Models\Product;
use App\Tenancy\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class StorefrontController extends Controller
{
    public function __construct(private readonly TenantContext $context) {}

    public function sitemap(Request $request): Response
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
            ->get(['slug', 'updated_at']);

        $categories = Category::query()
            ->where('tenant_id', $tenant->id)
            ->where('status', 'active')
            ->get(['slug', 'updated_at']);

        $xml = view('sitemap', [
            'products' => $products,
            'categories' => $categories,
        ])->render();

        return response($xml, 200, ['Content-Type' => 'application/xml']);
    }

    public function robots(Request $request): Response
    {
        $content = view('robots')->render();

        return response($content, 200, ['Content-Type' => 'text/plain']);
    }
}
