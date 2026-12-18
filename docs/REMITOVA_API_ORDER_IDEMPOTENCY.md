# RemitOva API order idempotency

`POST /api/v1/remitova/orders` requires `orders:write` and a UUID idempotency key. Supply it as either the `idempotency_key` JSON property or the `Idempotency-Key` HTTP header. This is now required so network retries cannot silently create duplicate orders and invoices.

Example:

```http
POST /api/v1/remitova/orders
X-Remitova-Identifier: your-identifier
X-Remitova-Secret: your-secret
Idempotency-Key: 2aa39d68-64a0-4e63-9225-f4e26d2a985e
Content-Type: application/json

{"package_id":42,"details":{"region":"Nairobi"},"domain":"example.test"}
```

The first successful request returns `201` with the order, invoice, and service-instance identifiers. A retry with the same key and semantically identical payload returns `200` with those same identifiers and `replayed: true`. Payload comparison is canonicalized for associative key order, integer/string IDs, and domain case. Reusing a key with a different payload or API user returns `409` without revealing the original order. A unique database constraint backs the protection across concurrent requests; the order, initial service instance, invoice, and audit row are persisted in one transaction.

The idempotency key and a SHA-256 request fingerprint are persisted on the order. Existing orders remain unaffected; the new fields are nullable for backward compatibility. This endpoint creates a pending order and an initial invoice. Positive totals are due; a zero-total invoice may be marked settled by the existing accounting rule. Neither case confirms external payment or delivery. Customer notification dispatch is not repeated for an idempotent replay.

Feature coverage: `tests/Feature/RemitovaApiOrderIdempotencyTest.php`. Run it and the complete PHP test suite in PHP/Composer-enabled CI before rollout.
