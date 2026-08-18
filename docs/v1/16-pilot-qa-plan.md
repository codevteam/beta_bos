# برنامه QA پایلوت

## کاربرد

این فایل مسیر QA پایلوت را تعریف می‌کند. این QA قبل از deploy واقعی اجرا می‌شود.

## وضعیت

فاز ۸ پذیرفته شده است. فاز ۹ فعال است. تسک جاری `T-516` است.

## دامنه T-516

T-516 مسیر کامل محصول را بررسی می‌کند. این تسک قابلیت جدید اضافه نمی‌کند.

مسیر باید این گام‌ها را پوشش دهد:

1. ثبت فروشگاه از site اصلی.
2. ورود مالک به store-admin.
3. ساخت category، product و variant.
4. upload media از Storage Bridge.
5. نمایش محصول در storefront.
6. ثبت customer در storefront.
7. افزودن محصول به cart.
8. checkout با آدرس ارسال.
9. پرداخت sandbox با FakePaymentService.
10. مشاهده order در storefront و store-admin.

## معیار پذیرش

- هر گام با دامنه توسعه درست اجرا شود.
- tenant از Host resolve شود.
- `tenant_id` از client پذیرفته نشود.
- storefront هیچ API key ارسال نکند.
- order شامل price، shipping و payment snapshot باشد.
- media از مسیر proxy backend نمایش داده شود.
- خطای ۴۰۱ به login هدایت شود.
- خطای validation پیام قابل فهم داشته باشد.
- هیچ secret، token، PII یا storage path خام در response یا bundle نباشد.

## ثبت نقص

هر نقص باید این داده‌ها را داشته باشد:

- شناسه نقص.
- severity: blocker، high، medium، low.
- مسیر بازتولید.
- نتیجه واقعی.
- نتیجه مورد انتظار.
- فایل یا route مرتبط.
- تصمیم: رفع در T-516 یا انتقال به task بعدی.

## خروجی لازم

ایجنت باید در پایان این موارد را ثبت کند:

- سناریوهای اجراشده.
- نقص‌های پیدا شده.
- نقص‌های اصلاح شده.
- نقص‌های منتقل شده.
- تست‌های focused.
- suite کامل backend.
- Pint.
- build چهار app.
- scan bundle و secret.

## محدودیت

T-516 برای QA است. قابلیت جدید commerce، درگاه production، inventory، analytics یا UX redesign اضافه نکن.
