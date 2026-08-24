# آرشیو تسک‌های پذیرفته‌شده

## کاربرد

این فایل فهرست تسک‌های پذیرفته‌شده را نگه می‌دارد. عامل این تسک‌ها را دوباره مرور نمی‌کند؛ مگر این‌که regression، رخداد امنیتی یا تغییر قرارداد ثبت شود.

## وضعیت

| تسک | وضعیت | موضوع |
|---|---|---|
| T-501 تا T-502 | DONE | storefront عمومی read-only و phase gate |
| T-503 تا T-505 | DONE | onboarding، auth، identity و notification |
| T-506 | DONE | commerce backend |
| T-507 | DONE | restore drill ایزوله |
| T-508 تا T-512 | DONE | media، domain acceptance و platform ops |
| T-513 تا T-514D | DONE | payment gate، customer auth و commerce |
| T-515 تا T-517 | DONE | pilot readiness، QA و production plan |
| T-518 | DONE | repository deployment pipeline |
| T-519 | DONE | repository monitoring و incident readiness |
| T-520 | DONE | UX، accessibility و translation boundary |
| T-521 | DONE | security review، CSP/CORS، auth، rate limit، media isolation و Playwright |
| T-524-A تا T-524-D | DONE | PostgreSQL test path، audit compatibility و PostgreSQL-only CI alignment |

## قاعدهٔ بازگشایی

تسک آرشیوشده فقط با یکی از این شواهد باز می‌شود:

- آزمون regression شکست‌خورده.
- رخداد امنیتی یا نشت داده.
- تغییر رسمی قرارداد API یا دامنهٔ محصول.
- نیاز عملیاتی که در T-521 تا T-523 پوشش ندارد.

Commitهای اصلی اخیر: `2b82903` برای T-519، `5601896` و `79d9c15` و `7f2e236` برای T-520.

تغییر محلی `.php/php.ini` خارج از scope پروژه است و آرشیو یا commit نمی‌شود.
