<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $store->name ?? __('Store') }}</title>
    <meta name="description" content="{{ $store->name ?? __('Store') }} - {{ __('Online shopping of quality products') }}">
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
        @if($categories->count() > 0)
            <section class="mb-12">
                <h2 class="text-2xl font-bold mb-6">{{ __('Categories') }}</h2>
                <div class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 gap-4">
                    @foreach($categories as $category)
                        <a href="/categories" class="block bg-white rounded-lg shadow-sm p-4 text-center hover:shadow-md transition">
                            <div class="text-lg font-semibold">{{ $category->name }}</div>
                            <div class="text-sm text-gray-500 mt-1">{{ $category->products->count() }} {{ __('Product') }}</div>
                        </a>
                    @endforeach
                </div>
            </section>
        @endif

        <section>
            <h2 class="text-2xl font-bold mb-6">{{ __('All Products') }}</h2>
            @if($products->count() > 0)
                <div class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 gap-6">
                    @foreach($products as $product)
                        <a href="/products/{{ $product->slug }}" class="block bg-white rounded-lg shadow-sm overflow-hidden hover:shadow-md transition">
                            @if($product->mediaAssets->isNotEmpty())
                                <img src="{{ url('/api/v1/media/'.$product->mediaAssets->first()->id) }}"
                                     alt="{{ $product->name }}"
                                     class="w-full h-48 object-cover">
                            @else
                                <div class="w-full h-48 bg-gray-100 flex items-center justify-center text-gray-400">
                                    {{ __('No Image') }}
                                </div>
                            @endif
                            <div class="p-4">
                                <h3 class="font-semibold text-lg mb-1">{{ $product->name }}</h3>
                                @if($product->variants->isNotEmpty())
                                    <p class="text-sm text-gray-500 mb-2">{{ $product->variants->first()->name }}</p>
                                    <p class="text-lg font-bold text-gray-900">
                                        {{ number_format($product->variants->first()->price) }} {{ __('Toman') }}
                                    </p>
                                @endif
                            </div>
                        </a>
                    @endforeach
                </div>
            @else
                <p class="text-gray-500 text-center py-12">{{ __('No products published yet.') }}</p>
            @endif
        </section>
    </main>

    <footer class="bg-white border-t mt-12">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-6 text-center text-gray-500 text-sm">
            © {{ date('Y') }} {{ $store->name ?? __('Store') }}. {{ __('All rights reserved.') }}
        </div>
    </footer>
</body>
</html>
