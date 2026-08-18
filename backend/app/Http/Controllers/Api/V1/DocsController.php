<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;

class DocsController extends Controller
{
    public function openapi(): JsonResponse
    {
        $spec = [
            'openapi' => '3.0.3',
            'info' => [
                'title' => config('app.name', 'Beta BOS'),
                'version' => '1.0.0',
            ],
            'paths' => [
                '/api/v1/public/products' => [
                    'get' => [
                        'summary' => 'List active products for the resolved tenant.',
                        'responses' => [
                            '200' => ['description' => 'Paginated product list.'],
                            '404' => ['description' => 'Tenant not found.'],
                        ],
                    ],
                ],
                '/api/v1/public/products/{slug}' => [
                    'get' => [
                        'summary' => 'Get active product detail by slug.',
                        'parameters' => [
                            ['name' => 'slug', 'in' => 'path', 'required' => true, 'schema' => ['type' => 'string']],
                        ],
                        'responses' => [
                            '200' => ['description' => 'Product detail with public media and active variants.'],
                            '404' => ['description' => 'Product or tenant not found.'],
                        ],
                    ],
                ],
                '/api/v1/public/categories' => [
                    'get' => [
                        'summary' => 'List active categories for the resolved tenant.',
                        'responses' => [
                            '200' => ['description' => 'Category list with active products.'],
                            '404' => ['description' => 'Tenant not found.'],
                        ],
                    ],
                ],
                '/api/v1/media/{mediaAsset}' => [
                    'get' => [
                        'summary' => 'Deliver public media asset.',
                        'parameters' => [
                            ['name' => 'mediaAsset', 'in' => 'path', 'required' => true, 'schema' => ['type' => 'integer']],
                        ],
                        'responses' => [
                            '200' => ['description' => 'Media stream.'],
                            '404' => ['description' => 'Media not found or private.'],
                        ],
                    ],
                ],
                '/api/v1/store/register' => [
                    'post' => [
                        'summary' => 'Register a new store.',
                        'responses' => [
                            '200' => ['description' => 'Store created with slug and api_key.'],
                        ],
                    ],
                ],
                '/api/v1/store/auth/login' => [
                    'post' => [
                        'summary' => 'Store admin login.',
                        'responses' => [
                            '200' => ['description' => 'Session created.'],
                            '401' => ['description' => 'Invalid credentials.'],
                        ],
                    ],
                ],
            ],
        ];

        return response()->json($spec);
    }
}
