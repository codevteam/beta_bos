# هویت، tenant و امنیت

## کاربرد

این فایل قوانین تشخیص tenant، auth، مدل هویت، حفاظت داده و رفتار امنیتی را ثبت می‌کند.

## tenant

- tenant در Core فقط از gateway credential معتبر تعیین می‌شود. Host فقط binding ثانویه با tenant gateway است.
- `tenant_id` از body، query یا route پذیرفته نمی‌شود.
- مدل tenant-owned از `BelongsToTenant` استفاده می‌کند.
- منبع tenant دیگر 404 می‌دهد، نه 403.
- host ناشناخته نباید وجود یا نام فروشگاه را افشا کند.
- storage، backup، log و support باید tenant-aware باشند.
- درخواست مستقیم browser به Core، حتی برای catalog عمومی، رد می‌شود.

مدل MVP پایگاه داده مشترک با `tenant_id` اجباری است. طراحی migration و backup باید مهاجرت آینده به database جدا را ممکن نگه دارد.

## مسیرهای auth

1. platform admin برای مدیریت کل.
2. store admin برای مدیریت فروشگاه.
3. customer برای storefront و order.

هر app فقط flow خودش را مصرف می‌کند. platform admin با tenant-owned identity قاطی نمی‌شود. session auth و app bootstrap جدا هستند.

## مدل هویت

- `users` رکورد پایه است.
- `user_identities` نقش و scope هویت را نگه می‌دارد.
- `identity_key` قطعی، خوانا و یکتا است.
- platform identity در کل سامانه یکتا است.
- staff و customer identity در tenant یکتا است.

الگوهای مرجع:

- `customer:{tenant_id}:{mobile}`
- `store_admin:{tenant_id}:{email}`
- `platform:{email}`

## کنترل‌های امنیتی

- secret، token، credential، PII و `storage_key` خصوصی در response، log، audit یا frontend bundle نیست.
- migration فقط additive و reversible است.
- reset، truncate و تغییر مخرب ممنوع است.
- هر write مسیر موفق، RBAC، isolation و edge case دارد.
- هر audited write rollback و failure atomicity دارد.
- side effect بیرون DB جبران محدود و قابل آزمون دارد.
- rate limit، security header، request ID و audit در مسیرهای حساس فعال هستند.

## مالکیت و خروج داده

داده تجاری فروشگاه محرمانه است. فروشگاه باید خروجی داده اصلی، policy حذف، retention backup و مسیر رخداد امنیتی مشخص داشته باشد.
