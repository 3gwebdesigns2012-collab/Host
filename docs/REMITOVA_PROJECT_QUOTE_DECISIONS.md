# Customer responses to project quotes

## Behavior

Administrators publish structured proposal versions from the project operations brief: a summary, up to ten line items (description, quantity, unit price), assumptions, exclusions, currency, and a validity date. The server calculates each line and total; staff cannot submit a separate total. Each published version is retained, and an idempotency key plus canonical request hash make an exact form retry safe while rejecting key reuse with changed proposal content. The current version's total/currency are reflected on the brief. Publishing requires a positive total, an open brief, and a validity date no more than one year away. Tax is not calculated in this workflow. A later version may replace the current version only before a customer decision.

Customers review the current proposal in **Portal → Quotes**, including line items and terms, and can respond while the brief is `quoted` and the proposal is still valid. The page labels it a proposal, not an invoice or signed contract, and offers explicit Accept and Decline actions. The authenticated customer must own the brief in the active tenant; other users' briefs are not disclosed. Legacy quoted briefs without a structured proposal remain responseable using the old amount-only snapshot behavior.

Each response is captured in `remitova_project_quote_decisions` with a snapshot of the amount, currency, title, customer note, decision, timestamp, and an idempotency UUID. For structured proposals it also stores the proposal ID/version and a complete immutable snapshot of the summary, line items, assumptions, exclusions, total, currency, and validity date. There is one recorded decision per brief. Retrying the same decision with the same key is safe and has no duplicate audit or notification side effects. A different or later decision is rejected; staff must follow up with the customer and handle scope changes through the existing review process.

The brief status is updated to `accepted` or `rejected`, an audit event `project_quote.customer_responded` is written, and tenant admins are notified in-app (respecting their notification preferences). These writes happen in one database transaction: if persistence or notification creation fails, the response is rolled back so a customer can retry. No external messaging is sent.

## Important limits

- Acceptance records customer intent only. It does **not** create an invoice, order, contract, milestone, or service instance.
- The quoted amount and currency are snapshots for an audit trail; they are not a payment instruction.
- A response cannot be changed through this endpoint. Contact the project team to discuss changes to scope or estimate.
- No registry, payment gateway, or other external provider is called.

## Operations and rollout

Apply migrations with the normal deployment migration process. Operators publish a structured proposal from the brief in RemitOva project operations; a plain manual transition to `quoted` without a proposal is rejected. Customers use `/portal/quotes`; operators review submissions and proposal-version history in the project operations workflow. Review tenant admin in-app notification preferences if an expected notification is suppressed. Check `remitova_project_quote_decisions` and audit logs when resolving customer disputes; do not treat an accepted quote as a generated invoice or signed contract.

Feature coverage is in `tests/Feature/RemitovaProjectQuoteDecisionTest.php`. Run the normal Laravel test suite and migration checks in an environment with PHP and Composer before production rollout.
