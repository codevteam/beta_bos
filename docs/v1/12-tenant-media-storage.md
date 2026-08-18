# معماری رسانهٔ tenant

## کاربرد

این فایل قرارداد نهایی محل نگهداری، upload، خواندن، حذف، hash و signature مدیای فروشگاه را تعریف می‌کند. مدیای سایت اصلی همچنان از storage خصوصی backend استفاده می‌کند.

## تصمیم

فایل مدیای هر فروشگاه در storage متعلق به همان فروشگاه نگهداری می‌شود. backend مالک فایل نیست؛ backend مالک metadata، مجوز، ارتباط فایل با محصول و وضعیت اعتبار فایل است.

backend همیشه مسیر خواندن مدیا را کنترل می‌کند. frontend نباید URL storage یا path خام را به کاربر نهایی بدهد.

## مدل استقرار

سرور فروشگاه می‌تواند shared hosting، VPS، dedicated server یا هر میزبان قابل دسترس دیگری باشد. نوع میزبان نباید قرارداد API را تغییر دهد.

برای میزبان‌هایی که امکان اجرای server-side دارند، فروشگاه یک `Storage Bridge` ارائه می‌کند. Bridge یک endpoint کوچک و محدود برای عملیات فایل است:

- `POST /media/{object_id}` برای upload یا replace
- `HEAD /media/{object_id}` برای بررسی metadata
- `GET /media/{object_id}` برای خواندن backend
- `DELETE /media/{object_id}` برای حذف

SPA فقط با این Bridge کار نمی‌کند. Bridge باید در سمت server میزبان اجرا شود. Vue app فقط درخواست مجاز و کوتاه‌عمر دریافت‌شده از backend را مصرف می‌کند.

## روش ارتباط

### مسیر اصلی

1. store-admin از backend برای فایل یک `object_id` و upload authorization می‌گیرد.
2. backend فقط tenant و مجوز کاربر را بررسی می‌کند.
3. frontend فایل را با authorization کوتاه‌عمر به Storage Bridge می‌فرستد.
4. Bridge فایل را در storage فروشگاه ذخیره می‌کند.
5. Bridge hash، اندازه، MIME و version را برمی‌گرداند.
6. backend metadata را با نتیجهٔ Bridge تطبیق می‌دهد.
7. backend signature را تولید یا ثبت می‌کند.
8. media فقط پس از وضعیت `ready` به محصول وصل می‌شود.

### مسیر fallback برای هاست محدود

اگر هاست Storage Bridge نداشته باشد:

1. frontend فایل را با upload موقت و محدود به backend می‌فرستد.
2. backend فایل را در quarantine کوتاه‌عمر نگه می‌دارد.
3. backend فایل را با SFTP، WebDAV یا adapter امن به storage فروشگاه منتقل می‌کند.
4. backend metadata را از مقصد می‌خواند و hash را دوباره بررسی می‌کند.
5. پس از تأیید، فایل quarantine حذف و media به `ready` تغییر می‌کند.

این fallback الزام «ذخیره قبل از ارسال به backend» را ندارد، اما برای shared hosting قابل اجرا‌تر است. این مسیر فقط fallback است.

## قرارداد metadata

رکورد media باید حداقل این موارد را نگه دارد:

- `tenant_id`
- `object_id`
- `storage_provider`
- `storage_endpoint_id`
- `content_hash` با الگوریتم ثابت، ترجیحاً SHA-256
- `size`
- `mime_type`
- `original_name` پاک‌سازی‌شده
- `version`
- `visibility`
- `status`: `pending`، `ready`، `failed` یا `deleted`
- `signature`
- زمان ایجاد و آخرین بررسی

`object_id` باید opaque و غیرقابل حدس باشد. path خام، credential و secret در response عمومی ذخیره یا نمایش داده نمی‌شود.

## signature و اعتبار فایل

signature باید به این داده‌ها وابسته باشد:

- tenant
- object ID
- version
- content hash
- size
- MIME
- زمان امضا

تغییر هرکدام از این موارد باید اعتبار signature را باطل کند. backend نباید فقط به hash ارسالی browser اعتماد کند. hash باید از Bridge یا مقصد storage تأیید شود.

## خواندن مدیا

backend همیشه authorization، tenant، attachment محصول، visibility و status را بررسی می‌کند. سپس فایل را از storage فروشگاه می‌خواند و به‌صورت stream به client می‌دهد.

برای کاهش فشار، backend می‌تواند cache کنترل‌شده داشته باشد؛ cache نباید منبع حقیقت یا محل دائمی فایل فروشگاه شود.

اگر storage فروشگاه در دسترس نباشد، پاسخ خطای کنترل‌شده داده می‌شود. این رفتار پذیرفته است؛ نگهداری فایل بر عهدهٔ فروشگاه است.

## امنیت

- endpoint storage فقط با credential محدودشده یا امضای کوتاه‌عمر کار می‌کند.
- endpoint دلخواه از client پذیرفته نمی‌شود.
- endpoint هر tenant باید در backend ثبت و allowlist شود.
- backend به URL یا path ارسالی client درخواست آزاد نمی‌فرستد.
- path traversal، SSRF، MIME spoofing و object ID قابل حدس باید مسدود شوند.
- upload باید size limit، MIME allowlist و timeout داشته باشد.
- delete باید tenant-aware، auditشده و قابل retry باشد.
- failure بین storage و database نباید media ناقص یا orphan بدون وضعیت بسازد.

## backup و خروج داده

فروشگاه مسئول backup فایل‌های خود است. Beta BOS باید metadata و contract خروجی را نگه دارد و policy backup و حذف را در قرارداد سرویس روشن کند. restore drill مدیای فروشگاه باید با storage واقعی همان فروشگاه یا adapter مشابه آن انجام شود.

## مرز پیاده‌سازی

- storage Laravel برای مدیای سایت اصلی باقی می‌ماند.
- `MediaStorageService` باید به driver قابل تعویض تبدیل شود.
- driver فعلی local یا S3 برای site و محیط توسعه حفظ می‌شود.
- driver جدید remote tenant storage برای فروشگاه اضافه می‌شود.
- تغییر این قرارداد قبل از نوشتن migration و production code باید با تست acceptance و failure atomicity شروع شود.

## ثبت endpoint در backend

مالک فروشگاه می‌تواند endpoint را از مسیرهای زیر مدیریت کند:

- `GET /api/v1/store/storage-endpoints`
- `POST /api/v1/store/storage-endpoints`
- `DELETE /api/v1/store/storage-endpoints/{id}` برای غیرفعال‌سازی

ثبت endpoint فقط با نقش `owner` مجاز است. backend فقط HTTPS را می‌پذیرد، آدرس‌های
خصوصی یا loopback را رد می‌کند و secret را به‌صورت encrypted نگه می‌دارد. secret
هرگز در response یا log نمایش داده نمی‌شود.

تا زمان اضافه شدن upload intent مستقیم برای browser، upload فعلی از مسیر fallback
backend به Bridge انجام می‌شود. این مسیر hash و MIME را در مقصد دوباره بررسی می‌کند.
