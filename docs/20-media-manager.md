# تصمیم معماری مدیریت رسانه

## قاعدهٔ اجرایی MVP

در MVP فقط رسانهٔ محصول و برند پشتیبانی می‌شود. یک asset باید به یک مالک منطقی (در
Catalog از طریق جدول `product_media` با ترتیب نمایش) متصل باشد، visibility صریح داشته
باشد و storage key خصوصی هرگز از API خارج نشود. معماری Storage Agent و کنترل‌پلین
توزیع‌شده برای بعد از پایلوت است؛ آن را پیش از کامل‌شدن چرخهٔ فروش نسازید.

**وضعیت ۲۰۲۶-۰۸-۰۸:** upload و attachment tenant-scoped، delivery کنترل‌شدهٔ public
و signed URL مجازشدهٔ private پیاده و با تست پوشش داده شده‌اند. `storage_key` از
پاسخ API و audit پنهان است. گیت Catalog بسته است؛ storefront هنوز شروع نشده و تا
پذیرش پنل حداقلی مالک وارد این مرحله نمی‌شود.

> این سند سبک هارمونیزه‌نشده داشت و در ۲۰۲۶-۰۸-۰۳ با بقیهٔ docs هماهنگ شد. محتوای فنی و نمودارها دست‌نخورده باقی مانده‌اند؛ فقط heading‌ها و ساختار فارسی شدند.

## مرور کلی

در Beta BOS تصمیم گرفته شده است که مدیریت فایل‌ها از محل ذخیره‌سازی فایل‌ها جدا شود.

هدف این معماری:

- کنترل کامل منطق فایل، امنیت، دسترسی و Metadata در BOS
- نگهداری فایل‌های فیزیکی روی سرور یا Storage متعلق به فروشگاه
- جلوگیری از وابستگی فروشگاه‌ها به Storage مرکزی
- ایجاد یک معماری قابل توسعه برای محصولات، چت، اسناد، فایل‌های خصوصی و سایر ماژول‌ها

این معماری بر اساس مفهوم جداسازی **Control Plane** (لایهٔ کنترل) و **Data Plane** (لایهٔ داده) طراحی می‌شود.

---

## تصمیم اصلی: BOS مسئول مدیریت فایل است، نه نگهداری فایل

Beta BOS مالک موارد زیر است:

- شناسهٔ فایل
- Metadata
- Permission
- Access Policy
- Integrity Check
- File Signature
- Audit Log
- ارتباط با Storage

اما فایل فیزیکی می‌تواند در Storage فروشگاه قرار داشته باشد.

---

## معماری

```
             Beta BOS
                │
                │
        Media Management Layer
                │
    ┌───────────┴────────────┐
    │                        │
Metadata Database        Permission Engine
                │
                │
        Shop Storage Agent
                │
                │
      Store Server Storage
```

---

## جریان دسترسی به رسانه

کاربر نباید مستقیماً به مسیر فایل دسترسی داشته باشد.

**نمونهٔ نامناسب:**

```
https://shop.com/storage/products/image.jpg
```

**نمونهٔ صحیح:**

```
https://shop.com/media/products/{uuid}
```

یا:

```
https://bos-domain.com/media/{uuid}
```

تمام درخواست‌ها باید از Media Layer عبور کنند.

---

## شناسهٔ رسانه

هر فایل دارای یک شناسهٔ عمومی است. پیشنهاد: استفاده از **ULID** یا **UUID امن**.

مثال: `01K1D91T8ABCDXYZ...`

این شناسه باید:

- قابل حدس نباشد
- برای URL مناسب باشد
- امکان مرتب‌سازی زمانی داشته باشد
- در دیتابیس قابل Index باشد

---

## موجودیت رسانه

نمونهٔ ساختار `media_assets`:

| فیلد | توضیح |
|------|-------|
| `id` | کلید اصلی |
| `uuid` | شناسهٔ عمومی |
| `shop_id` / `tenant_id` | مالک فروشگاه |
| `owner_type`, `owner_id` | مالک منطقی فایل (product, chat message, ...) |
| `storage_driver` | درایور ذخیره‌سازی (local, s3, minio, ...) |
| `storage_path` | مسیر فیزیکی |
| `original_name` | نام اصلی فایل |
| `mime_type` | نوع MIME واقعی |
| `size` | حجم به بایت |
| `hash` | SHA-256 محتوا |
| `signature` | امضای metadata |
| `visibility` | سطح دسترسی |
| `status` | وضعیت (active, deleted, ...) |
| `metadata` | JSON metadata اضافی |
| `created_at`, `updated_at` | زمان‌ها |

---

## مسئولیت ذخیره‌سازی

### BOS مسئول است برای:

- ایجاد Media Record
- تعیین Permission
- Validate Access
- بررسی Signature
- مدیریت Lifecycle فایل

### Shop Storage مسئول است برای:

- نگهداری فایل فیزیکی
- ارائهٔ فایل
- گزارش وضعیت Storage

---

## Storage Agent

هر فروشگاه می‌تواند یک Agent داشته باشد.

وظایف Agent:

- Upload فایل
- ذخیرهٔ فایل
- Stream فایل
- بررسی Integrity
- ارتباط امن با BOS

نمونهٔ ساختار:

```
Beta Shop Agent
    │
    ├── Storage
    ├── File Handler
    └── Security Layer
```

---

## امنیت فایل

هر فایل باید دارای Integrity Information باشد. اطلاعات ذخیره‌شده: `hash`, `signature`, `size`, `mime_type`, `created_at`.

### Hash

برای تشخیص تغییر فایل: `SHA256(file)`. در زمان Upload محاسبه و ذخیره می‌شود.

### Signature

برای جلوگیری از جعل Metadata: `signature = Sign(hash)` با کلید امن BOS ایجاد می‌شود.

در زمان دسترسی:

1. Hash فایل بررسی می‌شود.
2. Signature بررسی می‌شود.
3. Permission بررسی می‌شود.

---

## مدل کنترل دسترسی

فایل‌ها دارای سطح دسترسی هستند:

| سطح | توضیح | مثال |
|-----|-------|------|
| **PUBLIC** | قابل دسترسی عمومی | تصویر محصول، لوگو، Banner |
| **AUTHENTICATED** | فقط کاربران وارد شده | فایل‌های حساب کاربری |
| **OWNER** | فقط مالک فایل | مدارک خصوصی، فایل‌های شخصی |
| **GROUP** | برای گروه مشخص | فایل‌های Chat |
| **ROLE BASED** | بر اساس نقش | Admin, Seller, Support |
| **CUSTOM POLICY** | برای سناریوهای خاص | `canReadChatAttachment()`, `canDownloadInvoice()`, `canViewPrivateDocument()` |

---

## جریان درخواست رسانه

```
Request
   │
   ▼
Authentication
   │
   ▼
Find Media
   │
   ▼
Check Permission
   │
   ▼
Verify Signature
   │
   ▼
Generate Access Token
   │
   ▼
Stream File
```

---

## توکن دسترسی موقت

برای فایل‌های خصوصی بهتر است URL مستقیم دائمی داده نشود.

مثال: `/media/{uuid}?token=xxxxx`

Token شامل: `media_id`, `user_id`, `permission`, `expire_time`, `signature`.

---

## فایل‌های عمومی در برابر خصوصی

### فایل‌های عمومی

مثال: تصویر محصول. می‌توانند Cache شوند.

امکانات: CDN، Browser Cache، Image Optimization.

### فایل‌های خصوصی

مثال: Chat Attachment، Invoice، Private Document.

نیازمند: Authentication، Authorization، Expire Token، Audit Log.

---

## مزایا

- **استقلال فروشگاه** — فروشگاه مالک فایل‌های خودش باقی می‌ماند.
- **کاهش هزینهٔ Storage** — BOS نیاز به نگهداری حجم عظیم فایل ندارد.
- **مقیاس‌پذیری** — هر فروشگاه Storage خودش را مدیریت می‌کند.
- **انعطاف‌پذیری** — امکان استفاده از Local Storage، S3، MinIO، Cloudflare R2.

---

## ریسک‌ها و راهکارها

| ریسک | راهکار |
|------|--------|
| حذف فایل توسط فروشگاه | Integrity Check دوره‌ای |
| تغییر فایل خارج از سیستم | Hash Validation |
| عدم کیفیت Storage فروشگاه | Storage Health Monitoring |

---

## اصل مهم

BOS نباید مالک فایل‌های مشتری باشد. BOS باید مالک **Logic، Security، Permission، Metadata و Access Control** باشد. فایل می‌تواند کنار مشتری باقی بماند.

---

## توسعه‌های آینده

این معماری امکان اضافه‌کردن موارد زیر را فراهم می‌کند:

- Image Resize Service
- WebP/AVIF Generator
- Video Processing
- CDN Integration
- Virus Scan
- File Versioning
- Backup Strategy
- AI Image Analysis
- Content Search

---

## تصمیم نهایی

Beta BOS از معماری **Distributed Media Management** استفاده می‌کند:

```
Centralized Control
        +
Distributed Storage
```

مدیریت فایل در BOS انجام می‌شود، اما Storage می‌تواند متعلق به فروشگاه باشد. این تصمیم باعث می‌شود سیستم هم مستقل، هم امن و هم قابل توسعه برای یک Commerce OS واقعی باشد.
