# معیار پذیرش کاتالوگ و رسانه (P0)

**وضعیت در ۲۰۲۶-۰۸-۱۵ (پس از تکمیل پنل حداقلی مالک، storefront عمومی read-only، مدیریت سفارش backend و دسته‌بندی):** جریان اصلی API در
`CatalogAcceptanceTest` به‌صورت خودکار سبز است (۵ تست، ۳۰ assertion). همهٔ
سناریوهای منفی، delivery رسانهٔ public و policy امضاشده/مجازشدهٔ private نیز
با تست خودکار پوشش داده شده‌اند. Pint سبز است. اجرای کامل `artisan test`
۲۶۷ تست پاس / ۸۵۰ assertion است.
**گیت Catalog بسته است**؛ جبران واقعی
object تازه‌نوشته‌شده با Storage fake و `assertMissing` برای همان کلید اثبات شده است.

## پیش‌نیاز گیت

- ابتدا cache پیکربندی پاک و suite کامل سبز باشد؛ دستور دقیق در `AGENTS.md` است.
- CR-001 تا CR-003 و موارد stop-the-line در `AGENTS.md` باید حل شوند.
- migration فقط افزایشی باشد و rollback آن تست/بازبینی شود.

## سناریوی پذیرش اصلی

با یک کاربر دارای نقش Owner و Host متعلق به tenant A:

1. یک Category با نام و slug یکتا بسازید.
2. یک Product در وضعیت `draft` و متعلق به همان Category بسازید.
3. یک Variant با SKU یکتا، قیمت مثبت، موجودی و وضعیت `active` ایجاد کنید.
4. یک فایل JPEG، PNG یا WebP معتبر و حداکثر ۵ MiB آپلود و به Product متصل کنید.
5. ترتیب رسانه‌ها را با لیست کامل شناسه‌های متصل جابه‌جا کنید.
6. Product را به `active` تغییر دهید و با `GET` محصول، variant و رسانهٔ مرتب‌شده
   را بازیابی کنید.
7. برای هر write، audit event قابل‌مشاهده در پایگاه‌داده ایجاد شود، بدون secret،
   token یا `storage_key` خصوصی.
8. دسته‌بندی‌ها را لیست، ایجاد، ویرایش و حذف کنید؛ parent_id، sort_order و status
   پوشش داده شود.

## سناریوهای اجباری منفی

- Content editor می‌تواند Category/Product/Variant/Media را مدیریت کند، اما
  نمی‌تواند `stock_quantity` را تغییر دهد؛ Owner و Manager می‌توانند.
- عضو tenant B با Host خودش هر منبع tenant A را 404 می‌گیرد و نمی‌تواند Category،
  Product، Variant یا Media آن را بخواند، تغییر دهد، حذف کند یا به آن link بدهد.
- مقدار `tenant_id` در body اثر ندارد و نباید پذیرفته شود.
- slug و SKU تکراری در همان tenant پاسخ 422 می‌دهند؛ یکتایی بین tenantها به‌صورت
  مستقل بررسی می‌شود.
- Product بدون Variant فعال با قیمت معتبر نمی‌تواند `active` شود. این اعتبارسنجی
  نباید یک رکورد active نامعتبر را حتی موقتاً ذخیره کند.
- Variant فعال با قیمت صفر یا منفی رد می‌شود.
- upload با MIME نامعتبر یا بزرگ‌تر از ۵ MiB رد می‌شود؛ storage key در response
  یا audit ظاهر نمی‌شود.
- reorder باید دقیقاً همهٔ رسانه‌های متصل و هر شناسه را یک‌بار بگیرد؛ شناسهٔ
  خارجی، تکراری یا ناقص 422 می‌دهد.
- detach رسانهٔ متعلق به Product دیگر یا tenant دیگر 404 می‌دهد؛ پس از detach
  آخرین ارتباط، asset دیگر در پاسخ‌های کاتالوگ ظاهر نمی‌شود.
- Category با المنت فرعی (child) نمی‌تواند حذف شود مگر ابتدا offspringها حذف یا منتقل شوند.

## تست‌های مورد انتظار در کد

حداقل فایل/کلاس‌های زیر (یا معادل روشن آن‌ها) ایجاد شوند:

- `CatalogApiTest`: CRUD دسته و محصول، lifecycle و slug.
- `ProductVariantApiTest`: SKU، قیمت، موجودی و RBAC.
- `ProductMediaApiTest`: upload، detach، reorder، MIME/size و عدم افشای key.
- `CatalogAtomicityTest`: failure-injection برای CR-008 — audit fail، storage fail و
  compensation پس از DB rollback.
- `OwnerPanelTest`: login/logout session، CRUD محصول، دسته/variant/media و سناریوهای publish/acceptance.
- در هر فایل: happy path، tenant isolation و نقش غیرمجاز.

## سناریوهای پذیرش جدید برای پنل مالک

- مالک می‌تواند از پنل وارد شود، category و draft product ایجاد کند، variant فعال ایجاد کند، رسانه آپلود کند و محصول را به `active` منتشر کند.
- انتشار محصول بدون variant فعال یا بدون دادهٔ publishable رد می‌شود و خطای قابل‌فهم به کاربر نمایش داده می‌شود.
- پنل باید در صورت نبود احراز هویت، کاربر را به صفحه ورود هدایت کند و در صورت عدم دسترسی نقش، اجازهٔ write ندهد.
- برای خطاهای API، request_id در پاسخ دیده شود و اطلاعات حساس در پاسخ یا audit ظاهر نشود.

## سناریوهای پذیرش جدید برای storefront عمومی read-only

- مشتری ناشناس می‌تواند از endpoint عمومی محصول active همان tenant را با variant publishable و media public دریافت کند.
- draft/archived، variant غیرفعال و media private در پاسخ storefront ظاهر نمی‌شوند.
- endpoint عمومی برای دسته‌ها فقط دسته‌های active همان tenant و محصولات active همان tenant را بازمی‌گرداند.
- درخواست به host tenant A از tenant B در endpoint عمومی، فقط داده‌های tenant A را می‌بیند و tenant دیگر را در پاسخ نمی‌نماید.

### پوشش افزوده‌شده

- `CatalogAcceptanceTest`: مسیر کامل Owner، audit هر write، مخفی‌بودن `storage_key`،
  نادیده‌گرفتن `tenant_id` body و ۴۰۴ واقعی برای شناسهٔ منبع tenant دیگر.
- `ProductMediaApiTest`: upload، detach، reorder، MIME/size، عدم افشای key،
  reorder با ID تکراری (422)، reorder/detach با رسانهٔ Product دیگر (404),
  delivery public و signed URL برای private.
- `CatalogApiTest`: slug/SKU مستقل در دو tenant، audit برای update دسته/محصول،
  category CRUD با parent_id، sort_order و status.
- `ProductVariantApiTest`: SKU مستقل در دو tenant، audit برای update variant.

### باقی‌ماندهٔ تکمیل‌شده

- reorder با شناسهٔ تکراری → 422 تأیید شد.
- reorder/detach با رسانهٔ متصل به Product دیگر در همان tenant → 404 تأیید شد.
- slug و SKU تکراری در tenant دیگر مجاز و در tenant خودش 422 تأیید شد.
- update دسته/محصول/variant و detach audit event و redaction خود را با test
  مشخص اثبات کردند.
- route delivery عمومی فقط asset عمومی و active همان tenant را stream می‌کند.
- route delivery private با signed URL ( expiry + HMAC ) پیاده شد.
- سازگاری تراکنشی Catalog (CR-008): mutation کسب‌وکار و audit در `DB::transaction()`
  واحد قرار گرفتند؛ شکست audit هیچ رکورد یا pivot جدیدی باقی نمی‌گذارد.
- جبران storage برای media (CR-008): شکست DB پس از نوشتن فایل، object ذخیره‌شده
  را پاک می‌کند؛ شکست storage، هیچ mutation دیتابیسی رخ نمی‌دهد.
- `Storage::put() = false` به `InvalidArgumentException` تبدیل می‌شود و هیچ mutation
  دیتابیسی ایجاد نمی‌کند.

از `tests/Helpers/ActsAsTenantMember.php` برای request tenant استفاده کنید و
هر تست را با `RefreshDatabase` ایزوله نگه دارید.

## شرط پایان مرحله

همهٔ سناریوهای این سند به test خودکار تبدیل شده باشند، `artisan test` و
`pint --test` سبز باشند، routeها در `artisan route:list` دیده شوند، و یک رسانهٔ
public فقط از مسیر عمومیِ کنترل‌شده قابل دریافت باشد. برای رسانهٔ private نیز
سیاست delivery امضاشده/مجازشده ثبت شده است.
