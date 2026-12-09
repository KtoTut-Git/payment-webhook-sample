# Payment webhook sample (PHP 8.3)

A small, framework-free sample of the pattern I use for payment provider callbacks.
It is a simplified, sanitized example written for demonstration (drafted with AI assistance and reviewed by me); it is not code from any employer or client.

What it shows:

- **Signed webhooks:** HMAC-SHA256 over `timestamp.body`, constant-time comparison, replay window.
- **Idempotency:** a unique `event_id` is recorded inside the same transaction as the status change, so a repeated delivery is processed once.
- **Forward-only status transitions:** a late `failed` event cannot overwrite `paid`; the UPDATE is conditional on the current status, which protects against concurrent writers.
- **Amount check** before changing any status.
- **Reconciliation:** a fallback job asks the provider API about stale `pending` payments when a callback never arrived. It goes through the same `PaymentUpdater` as the webhook, so the rules cannot diverge.
- **Tests and static analysis:** PHPUnit 11 and PHPStan (level max).

```
composer install
composer test
composer analyse
```

Storage is SQLite in memory to keep the sample self-contained; the same schema and the conditional UPDATE work on MySQL
(`INSERT OR IGNORE` becomes `INSERT IGNORE`).
