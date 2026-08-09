<?php

namespace App\Http\Controllers;

use App\Enums\ProductStatus;
use App\Models\Category;
use App\Models\Product;
use App\Tenancy\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\App;
use Illuminate\View\View;

class StorefrontController extends Controller
{
    public function __construct(private readonly TenantContext $context) {}

    public function home(Request $request): View
    {
        if (! $this->context->hasTenant()) {
            abort(404);
        }

        App::setLocale('fa');
        $tenant = $this->context->tenant();

        $categories = Category::query()
            ->where('tenant_id', $tenant->id)
            ->where('status', 'active')
            ->with(['products' => function ($query): void {
                $query->where('status', ProductStatus::Active->value)
                    ->whereHas('variants', function ($sub): void {
                        $sub->where('status', 'active')->where('price', '>', 0);
                    })
                    ->with(['variants' => function ($query): void {
                        $query->where('status', 'active')->where('price', '>', 0);
                    }, 'mediaAssets' => function ($query): void {
                        $query->where('visibility', 'public');
                    }]);
            }])
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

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
            ->get();

        return view('storefront', [
            'categories' => $categories,
            'products' => $products,
            'store' => $tenant->store,
        ]);
    }

    public function product(Request $request, Product $product): View
    {
        if (! $this->context->hasTenant() || $product->tenant_id !== $this->context->id()) {
            abort(404);
        }

        if ($product->status !== ProductStatus::Active) {
            abort(404);
        }

        App::setLocale('fa');

        $product->load(['variants', 'mediaAssets']);

        return view('storefront-product', [
            'product' => $product,
            'store' => $this->context->tenant()->store,
        ]);
    }

    public function categories(Request $request): View
    {
        if (! $this->context->hasTenant()) {
            abort(404);
        }

        App::setLocale('fa');
        $tenant = $this->context->tenant();

        $categories = Category::query()
            ->where('tenant_id', $tenant->id)
            ->where('status', 'active')
            ->with(['products' => function ($query): void {
                $query->where('status', ProductStatus::Active->value)
                    ->whereHas('variants', function ($sub): void {
                        $sub->where('status', 'active')->where('price', '>', 0);
                    })
                    ->with(['variants' => function ($query): void {
                        $query->where('status', 'active')->where('price', '>', 0);
                    }, 'mediaAssets' => function ($query): void {
                        $query->where('visibility', 'public');
                    }]);
            }])
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        return view('storefront-categories', [
            'categories' => $categories,
            'store' => $tenant->store,
        ]);
    }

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
