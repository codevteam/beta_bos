# Beta BOS — فهرست کارها

## وضعیت

- T-501 تا T-521 آرشیو و DONE هستند، مگر موارد operational که در checklist
  مالک باقی مانده‌اند.
- T-524-A تا T-524-D DONE هستند.
- T-522 PROPOSED و منتظر تأیید scope مالک محصول است.
- T-523 NEXT عملیاتی و منتظر target واقعی است.

## T-522 — Pilot scope gate

- [ ] مالک tenant آزمایشی و دادهٔ seed را تأیید کند.
- [ ] مالک سناریوی registration تا order را تأیید کند.
- [ ] provider یا fake provider برای email، SMS، push و payment مشخص شود.
- [ ] معیار موفقیت و مسئول sign-off مشخص شود.
- [ ] DevOps topology و health موردنیاز pilot را تأیید کند.

## T-522-A — Tenant and domain binding

- [ ] تست host routing برای `store1.test`، `panel.store1.test` و `media.store1.test`.
- [ ] ثبت tenant و domain با isolation.
- [ ] unknown host پاسخ 404 بدهد.
- [ ] تست PostgreSQL و routing سبز شود.
- [ ] commit و push انجام شود.

## T-522-B — Seed catalog and media

- [ ] seed قابل تکرار برای category، product و media.
- [ ] media bridge فقط برای tenant درست کار کند.
- [ ] logo فروشگاه بدون افشای storage path نمایش داده شود.
- [ ] تست visibility و signed URL سبز شود.
- [ ] commit و push انجام شود.

## T-522-C — Customer commerce acceptance

- [ ] register و login customer.
- [ ] cart، checkout و order.
- [ ] snapshot قیمت، idempotency و stock safety.
- [ ] provider sandbox یا fake provider طبق تصمیم مالک.
- [ ] commit و push انجام شود.

## T-522-D — Pilot closeout

- [ ] browser/E2E repeatable سبز.
- [ ] manual checklist مالک آماده.
- [ ] defectها با severity و reproduction ثبت شوند.
- [ ] owner sign-off ثبت شود.
- [ ] commit و push انجام شود.

## T-523 — Operational restore drill

- [ ] target عملیاتی تعیین شود.
- [ ] backup storage و owner تعیین شود.
- [ ] PostgreSQL، Redis و media restore شوند.
- [ ] RPO/RTO واقعی اندازه‌گیری شود.
- [ ] tenant isolation و integrity بررسی شود.
- [ ] owner sign-off ثبت شود.

## قوانین ایمنی

- `.php/php.ini` هرگز stage، commit، reset یا حذف نشود.
- volumeهای PostgreSQL، Redis و media حذف نشوند.
- `docker compose down` volumeها را حذف نمی‌کند؛ `down -v` و `docker volume prune`
  بدون تأیید صریح مالک ممنوع است.
- secret، credential، PII و storage path خام در commit، log، response یا bundle ممنوع است.
