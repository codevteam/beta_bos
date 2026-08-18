# جریان‌های کاربر و اعلان‌ها

## کاربرد

این فایل مسیرهای اصلی ثبت فروشگاه، staff، customer، recovery، catalog و اعلان را توضیح می‌دهد.

## ثبت فروشگاه

1. مالک در `apps/site` ثبت‌نام می‌کند.
2. backend tenant و تنظیمات پایه را می‌سازد.
3. سایت `slug` و credential محدودشده دریافت می‌کند.
4. مالک با bootstrap امن وارد store-admin می‌شود.

ثبت فروشگاه در store-admin یا storefront انجام نمی‌شود.

در محیط توسعه، مسیر رسمی ثبت‌نام `http://beta-bos.test/store-register` است. پس از
ثبت موفق، backend tenant، دامنهٔ storefront و دامنهٔ پیش‌فرض store-admin را می‌سازد.
برای tenant با slug `store-1` این دو دامنه به‌ترتیب
`store-1.beta-bos.test` و `panel.store-1.beta-bos.test` هستند.

`api_key` فقط برای bootstrap اولیه برگردانده می‌شود. این مقدار secret است، نباید
در log یا bundle قرار بگیرد و اگر در محیط توسعه افشا شد باید rotate شود. ارتباط
store-admin و storefront از gateway به همان API Laravel می‌رود؛ `/api` سرویس API
جدید نیست.

## staff

1. staff در store-admin ثبت مستقیم یا دعوت می‌شود.
2. مالک یا manager approval را انجام می‌دهد.
3. identity به tenant همان فروشگاه وصل می‌شود.
4. نقش و policy دسترسی را محدود می‌کنند.

## customer

1. customer در storefront ثبت‌نام یا وارد می‌شود.
2. identity در tenant همان فروشگاه ساخته می‌شود.
3. customer catalog عمومی را می‌بیند.
4. order فقط در فاز commerce فعال می‌شود.

## recovery

بازیابی از site شروع می‌شود. مالک verification می‌کند. پس از موفقیت، credential قبلی revoke و credential جدید rotate می‌شود. secret در پاسخ یا log ثبت نمی‌شود.

## اعلان‌ها

notification یک domain tenant-aware است. کانال‌های MVP عبارت‌اند از `email` و `in-app`.

هر اعلان این اجزا را دارد:

- event record
- template
- channel delivery record
- user preference
- status و retry tracking

رویدادهای اصلی شامل ثبت فروشگاه، recovery، دعوت و approval، رخداد امنیتی، order و payment است. ارسال مستقیم و بدون delivery record قرارداد MVP نیست.
