# استراتژی بومی‌سازی API

> این سند در ۲۰۲۶-۰۸-۰۳ بازبینی و با `docs/19-foundation-design.md` هماهنگ شد. تصمیم اجرایی مرتبط: `D-016` در `docs/18-decisions.md`.

## مرور کلی

Beta BOS دو محیط با نیازهای بومی‌سازی متفاوت دارد:

1. **اپلیکیشن کسب‌وکار (Admin Panel)** — برای صاحبان فروشگاه، مدیران، توسعه‌دهندگان و پشتیبانی.
2. **Storefront (اپلیکیشن رو به مشتری)** — برای مشتریان.

این دو باید جداگانه رفتار شوند. اصل کلیدی: **backend هرگز متن ترجمه‌شدهٔ رو به مشتری تولید نمی‌کند؛ فقط کد پایدار و پارامتر می‌دهد و ترجمه وظیفهٔ frontend است.**

---

## قالب یکپارچهٔ پاسخ خطا

تمام پاسخ‌های خطا (هم Admin و هم Storefront) از یک قالب واحد پیروی می‌کنند:

```json
{
    "code": "product.not_found",
    "message": "Product not found.",
    "request_id": "req_01K1D91T8ABCDXYZ",
    "details": {}
}
```

| فیلد | حضور | توضیح |
|------|------|-------|
| `code` | همیشه | کد پایدار و مستقل از زبان (dot-notation). منبع حقیقت کلاینت. |
| `message` | شرطی | **فقط برای Admin** (انگلیسی، debug). برای Storefront `null` یا حذف می‌شود. |
| `request_id` | همیشه | شناسهٔ یکتا برای ردیابی و دیباگ. |
| `details` | اختیاری | زمینهٔ اضافی (مثلاً `entity`، `id`)؛ هرگز secret ندارد. |
| `errors` | شرطی | آرایهٔ خطاهای validation (زیر). |

### خطاهای validation

به‌جای قالب پیش‌فرض Laravel، validation همیشه ساختار یافته برمی‌گردد:

```json
{
    "code": "validation.failed",
    "message": null,
    "request_id": "req_...",
    "errors": [
        { "field": "title", "code": "required" },
        { "field": "price", "code": "numeric" },
        { "field": "name", "code": "min", "params": { "min": 3 } }
    ]
}
```

هر frontend با `field`، `code` و `params` متن localized خودش را نمایش می‌دهد.

---

## تشخیص کلاینت با `Accept-Language`

backend از HTTP header استاندارد `Accept-Language` برای تصمیم‌گیری استفاده می‌کند:

| `Accept-Language` | رفتار `message` |
|-------------------|-----------------|
| `en` یا غایب | انگلیسی کامل (حالت Admin/توسعه) |
| هر چیز دیگر (`fa`, `ar`, `de`, ...) | `null` (frontend خودش ترجمه می‌کند) |

این روش استاندارد HTTP است و به header سفارشی نیاز ندارد. Admin panel همیشه `Accept-Language: en` می‌فرستد (یا backend پیش‌فرض `en` را در نبود header می‌گیرد).

> **قانون:** کلاینت‌ها **هرگز** نباید به متن `message` وابسته باشند. این فیلد فقط برای دیباگ در محیط کسب‌وکار است. منبع حقیقت، `code` است.

---

## مسئولیت ترجمه

| لایه | مسئولیت |
|------|---------|
| Backend | تولید `code`، `field`، `params`، `request_id`. هیچ متن localized. |
| Admin frontend | نمایش `message` انگلیسی (یا ترجمهٔ داخلی خود). |
| Storefront frontend | ترجمهٔ `code` با فایل زبان خود. |

مثال: کد `product.not_found`

| محیط | نمایش |
|------|------|
| Admin (`en`) | `Product not found.` |
| Storefront (`fa`) | `محصول پیدا نشد.` |
| Storefront (`de`) | `Produkt wurde nicht gefunden.` |

افزودن زبان جدید به storefront **نیاز به تغییر backend ندارد** — فقط یک فایل ترجمهٔ جدید.

---

## قرارداد کد خطا

کدهای خطا باید پایدار، قابل پیش‌بینی و مستقل از زبان باشند.

**قواعد:**

- فقط lowercase
- dot-notation (`domain.event` یا `domain.rule`)
- هرگز متن ترجمه‌شده
- **پس از release هرگز تغییر نکنند** (افزودن مجاز، تغییر/حذف نه)

**نام‌گذاری پیشنهادی:**

```
validation.required
validation.numeric
validation.email
validation.unique
validation.exists
validation.min
validation.max

auth.invalid_credentials
auth.unauthorized
auth.access_denied
auth.otp_expired

tenant.not_resolved
tenant.suspended

product.not_found
product.out_of_stock
product.inactive

cart.empty
cart.not_found

coupon.expired
coupon.invalid

payment.failed
payment.cancelled
payment.not_supported

order.not_found
order.invalid_status
```

---

## فایل‌های ترجمهٔ frontend

هر storefront/theme فایل‌های زبان خود را دارد:

```
themes/default/lang/en.json
themes/default/lang/fa.json
themes/default/lang/de.json
themes/default/lang/ar.json
```

نمونهٔ `fa.json`:

```json
{
    "validation.required": "وارد کردن این فیلد الزامی است.",
    "validation.min": "حداقل {min} کاراکتر لازم است.",
    "product.not_found": "محصول پیدا نشد.",
    "cart.empty": "سبد خرید خالی است.",
    "payment.failed": "پرداخت ناموفق بود."
}
```

`{min}` از `params` پاسخ API جایگذاری می‌شود.

---

## وضعیت کدهای HTTP

کدهای وضعیت به‌همان ترتیب استاندارد RFC با `code` داخلی:

| HTTP | معنی | نمونهٔ `code` |
|------|------|---------------|
| `200` | موفق | — |
| `201` | ایجاد شد | — |
| `204` | بدون محتوا | — |
| `400` | خطای درخواست/کلی | `validation.failed` |
| `401` | احراز هویت نشده | `auth.unauthorized` |
| `403` | ممنوع | `auth.access_denied` |
| `404` | پیدا نشد | `*.not_found` |
| `422` | خطای validation | `validation.*` |
| `429` | محدودیت نرخ | `rate_limited` |
| `500` | خطای سرور | `server.error` |

---

## خلاصهٔ معماری

| | Admin Panel | Storefront |
|---|---|---|
| زبان پیش‌فرض | English | Store Locale (`fa`) |
| `Accept-Language` | `en` | `fa`/`ar`/... |
| `message` | انگلیسی (debug) | `null` |
| منبع نمایش | `code` + ترجمهٔ داخلی | `code` + فایل زبان theme |

---

## مزایا

- جدایی کامل منطق کسب‌وکار از بومی‌سازی
- قرارداد API پایدار
- افزودن زبان بدون تغییر backend
- ترجمهٔ مختص هر theme
- کلاینت‌های موبایل/وب/دسکتاپ از یک API مشترک استفاده می‌کنند
- backend تمیزتر و هزینهٔ نگهداری کمتر
