# Beta BOS Store Media Bridge

## کاربرد

این برنامه یک HTTP bridge کوچک برای storage مدیای یک فروشگاه است. برنامه روی shared hosting، VPS یا سرور اختصاصی اجرا می‌شود. این برنامه بخشی از سایت عمومی نیست و باید فقط با HTTPS منتشر شود.

## قرارداد

- `POST /media/{object_id}` با multipart field به نام `file`
- `GET /media/{object_id}` برای خواندن backend
- `HEAD /media/{object_id}` برای metadata
- `DELETE /media/{object_id}` برای حذف

هر درخواست باید این headerها را داشته باشد:

- `X-Beta-Bos-Tenant`
- `X-Beta-Bos-Object`
- `X-Beta-Bos-Timestamp`
- `X-Beta-Bos-Signature`

signature با secret مشترک endpoint و canonical request ساخته می‌شود:

```text
METHOD
/media/{object_id}
timestamp
object_id
sha256
size
```

برای `DELETE` مقدار hash خالی و size برابر صفر است.

## نصب

1. PHP `8.2` یا بالاتر و extension `fileinfo` را فعال کن.
2. `public/` را document root کن.
3. `MEDIA_ROOT` را خارج از document root قرار بده.
4. secret را از secret store یا environment امن وارد کن.
5. فقط HTTPS را فعال کن.
6. endpoint را در backend برای همان tenant ثبت کن.

## تنظیمات

```text
MEDIA_ROOT=/var/lib/beta-bos-media
MEDIA_BRIDGE_SECRET=from-secret-store
MEDIA_MAX_BYTES=5242880
MEDIA_TIMESTAMP_TOLERANCE=300
```

## محیط توسعهٔ جدا

برای اجرای Bridge در محیط توسعه، از compose مستقل و volume مستقل استفاده کنید:

```powershell
$env:MEDIA_BRIDGE_SECRET = 'local-drill-secret'
docker compose -p beta-bos-media -f docker-compose.media-bridge.yml up -d --build
```

آدرس محلی Bridge برابر `http://127.0.0.1:8088` است. این HTTP فقط برای drill
ایزولهٔ توسعه است؛ endpoint tenant در محیط واقعی باید HTTPS باشد.

این برنامه path خام، secret و metadata داخلی را در پاسخ عمومی نمایش نمی‌دهد. object ID فقط با الگوی امن پذیرفته می‌شود.
