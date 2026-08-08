@extends('layouts.owner')

@section('title', 'محصولات')

@section('content')
    <h2>محصولات</h2>
    <p>در این بخش یک فرم ساده برای ثبت محصول و نمایش محصولات افزوده‌شده در دمو وجود دارد.</p>

    @if (session('message'))
        <p style="background: #ecfdf3; color: #166534; padding: .75rem 1rem; border-radius: 8px;">
            {{ session('message') }}
        </p>
    @endif

    <form method="POST" action="/owner/products" style="display:grid; gap:.75rem; margin:1rem 0 1.5rem; max-width: 480px;">
        @csrf
        <label>نام محصول</label>
        <input type="text" name="name" required style="padding:.6rem .75rem;" />

        <label>قیمت</label>
        <input type="number" name="price" min="0" step="1000" required style="padding:.6rem .75rem;" />

        <label>وضعیت</label>
        <select name="status" style="padding:.6rem .75rem;">
            <option value="draft">پیش‌نویس</option>
            <option value="published">منتشرشده</option>
        </select>

        <button type="submit" style="padding:.75rem 1rem; border:0; background:#2563eb; color:white; border-radius:8px; cursor:pointer;">ثبت محصول</button>
    </form>

    <h3>محصولات ثبت‌شده</h3>
    @if (empty($products))
        <p>هنوز محصولی ثبت نشده است.</p>
    @else
        <ul style="padding-inline-start: 1.25rem;">
            @foreach ($products as $product)
                <li style="margin-bottom:.6rem;">
                    <strong>{{ $product['name'] }}</strong>
                    — {{ number_format((float) $product['price'], 0, '.', ',') }} تومان
                    — {{ $product['status'] === 'published' ? 'منتشرشده' : 'پیش‌نویس' }}
                </li>
            @endforeach
        </ul>
    @endif
@endsection
