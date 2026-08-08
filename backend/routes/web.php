<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('owner.landing');
});

Route::get('/owner/dashboard', function () {
    return view('owner.dashboard');
});

Route::match(['GET', 'POST'], '/owner/products', function (Request $request) {
    $products = $request->session()->get('owner_products', []);

    if ($request->isMethod('post')) {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'price' => ['required', 'numeric', 'min:0'],
            'status' => ['required', 'in:draft,published'],
        ]);

        $products[] = [
            'name' => $data['name'],
            'price' => (float) $data['price'],
            'status' => $data['status'],
        ];

        $request->session()->put('owner_products', $products);

        return redirect('/owner/products')->with('message', 'محصول با موفقیت ثبت شد.');
    }

    return view('owner.products', ['products' => $products]);
});
