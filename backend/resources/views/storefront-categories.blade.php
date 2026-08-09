<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ __('Categories') }} - {{ $store->name ?? __('Store') }}</title>
    <meta name="description" content="{{ __('Product categories') }} {{ $store->name ?? __('Store') }}">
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
        <h1 class="text-3xl font-bold mb-8">{{ __('Categories') }}</h1>

        @if($categories->count() > 0)
            <div class="space-y-8">
                @foreach($categories as $category)
                    <section class="bg-white rounded-lg shadow-sm p-6">
                        <div class="flex justify-between items-center mb-4">
                            <h2 class="text-xl font-bold">{{ $category->name }}</h2>
                            <span class="text-gray-500">{{ $category->products->count() }} {{ __('Product') }}</span>
                        </div>

                        @if($category->products->isNotEmpty())
                            <div class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 gap-4">
                                @foreach($category->products as $product)
                                    <a href="/products/{{ $product->slug }}" class="block rounded-lg overflow-hidden hover:shadow-md transition">
                                        @if($product->mediaAssets->isNotEmpty())
                                            <img src="{{ url('/api/v1/media/'.$product->mediaAssets->first()->id) }}"
                                                 alt="{{ $product->name }}"
                                                 class="w-full h-32 object-cover">
                                        @else
                                            <div class="w-full h-32 bg-gray-100 flex items-center justify-center text-gray-400 text-sm">
                                                {{ __('No Image') }}
                                            </div>
                                        @endif
                                        <div class="p-3">
                                            <h3 class="font-medium text-sm mb-1 truncate">{{ $product->name }}</h3>
                                            @if($product->variants->isNotEmpty())
                                                <p class="text-sm font-bold">
                                                    {{ number_format($product->variants->first()->price) }} {{ __('Toman') }}
                                                </p>
                                            @endif
                                        </div>
                                    </a>
                                @endforeach
                            </div>
                        @else
                            <p class="text-gray-500">{{ __('No products in this category') }}</p>
                        @endif
                    </section>
                @endforeach
            </div>
        @else
            <p class="text-gray-500 text-center py-12">{{ __('No Categories or Products Published') }}</p>
        @endif
    </main>

    <footer class="bg-white border-t mt-12">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-6 text-center text-gray-500 text-sm">
            © {{ date('Y') }} {{ $store->name ?? __('Store') }}. {{ __('All rights reserved.') }}
        </div>
    </footer>
</body>
</html>
