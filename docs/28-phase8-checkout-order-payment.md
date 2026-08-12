# Phase 8 — Checkout / Order / Payment Contract

**وضعیت:** در حال طراحی و پیاده‌سازی  
**تاریخ:** ۲۰۲۶-۰۸-۱۲

## اهداف غیرقابل‌مذاکره

1. مشتری بتواند سبد خرید بسازد، checkout کند و پرداخت را تکمیل کند.
2. backend منبع حقیقت سفارش و پرداخت باشد.
3. UI هیچ اعتماد مستقیمی به state client برای قیمت یا وضعیت نداشته باشد.
4. tenant isolation، auth مشتری، idempotency و snapshot قیمت از همان ابتدا رعایت شوند.

## قرارداد API

### Cart

| Method | Path | توضیحات |
|--------|------|---------|
| `GET` | `/api/v1/cart` | دریافت سبد خرید فعلی |
| `POST` | `/api/v1/cart/items` | افزودن آیتم به سبد |
| `PATCH` | `/api/v1/cart/items/{itemId}` | به‌روزرسانی تعداد آیتم |
| `DELETE` | `/api/v1/cart/items/{itemId}` | حذف آیتم از سبد |
| `DELETE` | `/api/v1/cart` | پاک کردن کامل سبد |

**نکات:**
- Cart بر اساس session (guest) یا کاربر احراز هویت (customer) resolve می‌شود.
- tenant از Host ریزالو می‌شود.
- قیمت variant در لحظه افزودن به سبد snapshot می‌شود.
- موجودی در checkout بررسی می‌شود، نه در افزودن به سبد.

### Checkout

| Method | Path | توضیحات |
|--------|------|---------|
| `POST` | `/api/v1/checkout` | ایجاد سفارش از سبد یا آیتم‌های مستقیم |

**Request:**
- Header: `Idempotency-Key` (الزامی)
- Body:
  - `items` (اختیاری): آرایه‌ای از `{ variant_id, quantity }` برای checkout مستقیم
  - یا استفاده از cart در صورت عدم ارسال `items`
  - `customer_name`, `customer_email`, `shipping_address`, `notes`

**Response:**
- `201 Created`
- `order`: سفارش ایجاد شده با تمام فیلدها
- `payment`: اطلاعات initiate پرداخت شامل `provider_payment_id`, `callback_url`, `callback_payload`, `callback_signature`

**قوانین:**
- اگر `items` در body باشد، cart استفاده نمی‌شود.
- اگر `items` در body نباشد، cart خالی نباید باشد.
- stock در لحظه checkout رزرو می‌شود (row lock).
- قیمت variant در لحظه checkout به order_items snapshot می‌شود.
- idempotency key از header می‌آید؛ replay همان سفارش را برمی‌گرداند.
- tenant isolation همیشه رعایت می‌شود.

### Orders (Customer)

| Method | Path | توضیحات |
|--------|------|---------|
| `GET` | `/api/v1/orders` | لیست سفارش‌های مشتری |
| `GET` | `/api/v1/orders/{order}` | جزئیات سفارش مشتری |

**نکات:**
- فقط سفارشات همان tenant و همان کاربر (یا guest با同一 session) نمایش داده می‌شود.
- 404 برای دسترسی به سفارش tenant دیگر.

### Payment Callback

| Method | Path | توضیحات |
|--------|------|---------|
| `POST` | `/api/v1/payments/callback` | callback پرداخت |

**قوانین:**
- HMAC signature verification با `X-Signature` header.
- amount و currency در callback با payment ثبت شده تطبیق داده می‌شود.
- replay safe: اگر payment در حالت final باشد، پردازش تکرار نمی‌شود.
- order status به `paid` و payment status به `succeeded` تغییر می‌کند.

## اصول طراحی

1. **Tenant Isolation:** cart، order و payment همیشه tenant_id از Host ریزالو می‌شود.
2. **Customer Auth:** cart می‌تواند session-based (guest) یا user-based (customer) باشد. checkout و order history نیاز به احراز هویت مشتری دارند.
3. **Idempotency:** checkout با `Idempotency-Key` header idempotent است. payment callback نیز idempotent است.
4. **Price Snapshot:** قیمت variant در لحظه checkout به `order_items.price` ثبت می‌شود. تغییر قیمت variant بعد از checkout روی order مؤثر نیست.
5. **Stock Reservation:** stock در checkout رزرو می‌شود. اگر checkout cancel شود، stock بازگشت داده می‌شود.
6. **No Client Trust:** backend قیمت نهایی را محاسبه می‌کند. client فقط variant_id و quantity ارسال می‌کند.
7. **Cart State:** cart در backend ذخیره می‌شود (session یا user scoped). client cart را از backend می‌خواند.

## ساختار داده‌ها

### Cart
- `id`, `tenant_id`, `user_id` (nullable), `session_id` (nullable), `created_at`, `updated_at`

### CartItem
- `id`, `cart_id`, `variant_id`, `quantity`, `price` (snapshot), `created_at`, `updated_at`

### Order
- موجود: `id`, `tenant_id`, `user_id`, `status`, `total_amount`, `currency`, `shipping_fee`, `idempotency_key`, `customer_name`, `customer_email`, `shipping_address`, `notes`, `paid_at`, `cancelled_at`

### OrderItem
- موجود: `order_id`, `variant_id`, `sku`, `name`, `price`, `quantity`, `total_amount`

### Payment
- موجود: `id`, `tenant_id`, `order_id`, `status`, `amount`, `currency`, `provider_payment_id`, `idempotency_key`, `provider_callback`, `succeeded_at`, `failed_at`

## acceptance testها

- cart add/remove/update
- checkout happy path (from cart and direct items)
- checkout with customer auth
- payment callback success/failure
- idempotency replay (checkout and callback)
- tenant isolation (cross-tenant cart/order access denied)
- price snapshot (variant price change after checkout doesn't affect order)
- stock reservation and release on cancel
- auth mismatch (store admin cannot access customer orders)
