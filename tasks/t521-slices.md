# T-521 — تقسیم کار به Sliceهای کوچک

هر slice هدف، فایل، تست و commit مستقل دارد. عامل فقط slice مشخص‌شده را اجرا
کند. بازبینی دوبارهٔ sliceهای DONE ممنوع است، مگر regression قابل تکرار وجود
داشته باشد.

## وضعیت sliceها

| Slice | موضوع | وضعیت |
|---|---|---|
| T-521-A | اجرای واقعی browser و Playwright | ACTIVE |
| T-521-B | قرارداد request ID و log correlation | DONE در commit 61fcc06 |
| T-521-C | rate-limit identity و 429 | DONE در commit 61fcc06 |
| T-521-D | CSP/CORS و production config | DONE repository-owned؛ manual config باقی است |
| T-521-E | media tenant isolation و signed URL | DONE در commit 61fcc06 |
| T-521-F | جمع‌بندی نهایی و بستن T-521 | NEXT بعد از A |

## قانون اجرای slice

هر عامل باید فقط این موارد را تحویل دهد:

1. یک هدف محدود.
2. حداکثر چند فایل مرتبط.
3. تست focused همان slice.
4. نتیجهٔ واقعی تست.
5. مستندات همان slice.
6. یک commit و push.

suite کامل فقط در T-521-F اجرا شود، مگر برای تشخیص شکست لازم باشد.

## T-521-A — Browser execution

هدف: اجرای واقعی Playwright و ثبت نتیجه. این slice نباید منطق production را
تغییر دهد، مگر config اجرای تست.

- ابتدا Chrome یا Edge نصب‌شدهٔ سیستم را پیدا کن.
- اگر browser موجود است، با channel یا executable path موجود اجرا کن.
- اگر browser موجود نیست، فقط blocker را ثبت کن و نصب browser یا تغییرات بزرگ
  dependency انجام نده.
- Vite appها و backend را با environment قابل تکرار اجرا کن.
- اجرای واقعی SPA، console، CSP violation، routing و CSRF browser flow را
  ثبت کن.
- فقط Playwright را اجرا کن؛ backend security را دوباره پیاده‌سازی نکن.

معیار پذیرش: تعداد passed/failed/skipped و command واقعی ثبت شود. تا اجرای
موفق browser، T-521-F نباید فعال شود.

## T-521-F — Final closeout

پس از موفقیت A:

- نتیجهٔ sliceهای A تا E را جمع کن.
- فقط manual checks و external blockers باقی‌مانده را ثبت کن.
- T-521 را DONE کن و T-522 را NEXT نگه دار.
- full backend suite، Pint، چهار build و scan را یک‌بار اجرا کن.

## Prompt policy

Prompt هر slice باید کوتاه باشد و فقط همان slice را درخواست کند. از promptهای
ترکیبی برای auth، media، CSP، frontend و deployment استفاده نشود.
