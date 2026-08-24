# مسیر commerce و accounting

## کاربرد

این فایل مسیر تکمیل commerce و طراحی accounting را مشخص می‌کند. این قابلیت‌ها تا عبور گیت پایلوت وارد implementation نمی‌شوند.

## وضعیت commerce

Commerce پایه پذیرفته شده است: catalog، cart، checkout، order، payment، shipping، snapshot، idempotency، callback signature، stock safety و tenant isolation.

## کارهای بعدی commerce

1. T-521 امنیت مسیرهای موجود را نهایی کرده است.
2. T-522 پس از تأیید scope مالک، tenant پایلوت و دادهٔ آزمایشی را آماده کند.
3. T-523 restore production-like را اثبات کند.
4. بعد از پایلوت، reconciliation پرداخت، refund policy، return policy، inventory ledger و گزارش سفارش بررسی شود.

## مرز تصمیم و پیاده‌سازی

انتخاب providerهای payment، email، SMS و push تصمیم مالک محصول است. Developer تا
ثبت این تصمیم فقط از fake provider یا sandbox مصوب استفاده می‌کند و secret واقعی
را در repository یا chat قرار نمی‌دهد. DevOps مسئول آماده‌سازی runtime و secret
injection پس از تصمیم مالک است.

## accounting پیشنهادی

Accounting باید با order state و payment history جدا بماند. طراحی آینده باید این اجزا را بررسی کند:

- chart of accounts.
- journal entry دوطرفه و immutable.
- invoice و credit note.
- payment settlement و fee.
- refund و chargeback.
- tax و currency.
- reconciliation با provider پرداخت.
- audit trail و export.
- period close و اصلاح کنترل‌شده.

## گیت ورود accounting

- قرارداد order و payment پایدار باشد.
- business owner و قوانین مالی مشخص باشند.
- کشور، ارز، مالیات و دورهٔ حسابداری مشخص باشد.
- reconciliation واقعی با یک provider sandbox اثبات شود.
- migration و audit policy مستقل طراحی شود.

Accounting فعلاً در وضعیت `پارک‌شده` است و نباید به‌صورت حدسی پیاده‌سازی شود.
