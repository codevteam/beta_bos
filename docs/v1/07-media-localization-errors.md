# رسانه، بومی‌سازی و قرارداد خطا

## کاربرد

این فایل قرارداد مشترک فایل، ترجمه، validation و error response را مشخص می‌کند.

## رسانه

همهٔ عملیات upload، list، reorder، detach، delete، public delivery و signed delivery از API عبور می‌کنند.

- UI storage path خام را نمایش نمی‌دهد.
- API بعد از upload URL یا signed URL قابل مصرف می‌دهد.
- policy public/private از backend می‌آید.
- failure در storage یا audit نباید رکورد ناقص بسازد.
- cleanup فقط فایل همان tenant و همان عملیات را هدف می‌گیرد.

## بومی‌سازی

- backend متن نهایی UI تولید نمی‌کند.
- backend `code`، `params` و `request_id` می‌دهد.
- frontend با translation key متن را می‌سازد.
- متن فارسی در label، placeholder، helper، button و error به صورت hardcoded ممنوع است.
- هر app language bundle مستقل دارد.
- validation در Vue و Laravel باید هم‌معنا باشد.

## قالب خطا

```json
{
  "code": "validation.failed",
  "message": null,
  "request_id": "req_example",
  "errors": [
    { "field": "title", "code": "required", "params": {} }
  ]
}
```

قواعد:

- `code` پایدار و lowercase با dot-notation است.
- `request_id` را سرور تولید می‌کند.
- `message` منبع حقیقت frontend نیست.
- `details` فقط داده غیرحساس و لازم را دارد.
- trace، query، config، secret و PII در پاسخ نیست.
- خطای منبع tenant دیگر 404 است.

نمونه codeها: `auth.unauthorized`، `tenant.not_resolved`، `product.not_found`، `validation.failed`، `rate_limited` و `server.error`.

