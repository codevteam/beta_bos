<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $product->name }} - {{ $store->name ?? __('Store') }}</title>
    <meta name="description" content="{{ $product->description ?: $product->name }}">
    <meta name="robots" content="index, follow">
    @vite(['resources/css/app.css'])
</head>
<body class="bg-gray-50 text-gray-900">
    <header class="bg-white shadow-sm sticky top-0 z-50">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="flex justify-between items-center h-16">
                <a href="/" class="text-xl font-bold text-gray-900">
                    {{ $store->name ?? __('Store') }}
                </a>
                <nav class="flex gap-6">
                    <a href="/categories" class="text-gray-600 hover:text-gray-900 font-medium">{{ __('Categories') }}</a>
                </nav>
            </div>
        </div>
    </header>

    <main class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8">
        <a href="/" class="text-blue-600 hover:text-blue-800 mb-4 inline-block">&larr; {{ __('Back to Store') }}</a>

        <div class="bg-white rounded-lg shadow-sm overflow-hidden">
            <div class="md:flex">
                <div class="md:w-1/2">
                    @if($product->mediaAssets->isNotEmpty())
                        <img src="{{ url('/api/v1/media/'.$product->mediaAssets->first()->id) }}"
                             alt="{{ $product->name }}"
                             class="w-full h-96 object-cover">
                    @else
                        <div class="w-full h-96 bg-gray-100 flex items-center justify-center text-gray-400">
                            {{ __('No Image') }}
                        </div>
                    @endif
                </div>

                <div class="md:w-1/2 p-6">
                    <h1 class="text-3xl font-bold mb-4">{{ $product->name }}</h1>

                    @if($product->description)
                        <p class="text-gray-600 mb-6">{{ $product->description }}</p>
                    @endif

                    @if($product->variants->isNotEmpty())
                        <div class="mb-6">
                            <h3 class="text-lg font-semibold mb-3">{{ __('Available Variants') }}</h3>
                            <div class="space-y-3">
                                @foreach($product->variants as $variant)
                                    <div class="border rounded-lg p-4 flex justify-between items-center">
                                        <div>
                                            <div class="font-medium">{{ $variant->name }}</div>
                                            <div class="text-sm text-gray-500">{{ __('In Stock') }}: {{ $variant->stock_quantity }} {{ __('Unit') }}</div>
                                        </div>
                                        <div class="text-lg font-bold">
                                            {{ number_format($variant->price) }} {{ __('Toman') }}
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    @else
                        <p class="text-gray-500 mb-6">{{ __('Out of Stock') }}</p>
                    @endif
                </div>
            </div>
        </div>
    </main>

    <footer class="bg-white border-t mt-12">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-6 text-center text-gray-500 text-sm">
            © {{ date('Y') }} {{ $store->name ?? __('Store') }}. {{ __('All rights reserved.') }}
        </div>
    </footer>
</body>
</html>
