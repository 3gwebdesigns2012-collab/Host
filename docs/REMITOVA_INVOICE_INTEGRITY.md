# Invoice line integrity checks

When `BillingService::issueInvoice` issues a draft invoice, it computes and stores SHA-256 over the canonical JSON line array. The application checks a present line hash before creating an online payment, recording a verified/admin-entered payment, applying account credit, or re-issuing an already-issued invoice. A mismatch blocks the payment/credit operation and requires billing review; do not edit the invoice rows to bypass this check.

The Eloquent `Invoice` model also rejects changes to published invoice identity, ownership, order linkage, amounts, currency, line items, or hash. Core issuance and payment paths use query-builder updates for lifecycle fields, so this guard is not a database trigger. Privileged direct SQL can still bypass application checks. The stored checksum covers line items, not invoice totals, ownership, or other metadata. Existing issued invoices without a hash remain accepted for compatibility, and query-builder updates can bypass the Eloquent guard. Treat this as line-tamper detection on application money paths, not as a complete accounting audit or database-level immutability guarantee.

Feature coverage is in `tests/Feature/RemitovaInvoiceIntegrityTest.php`. Run the PHP feature suite in CI before release; PHP/Composer are unavailable in the current agent environment.
