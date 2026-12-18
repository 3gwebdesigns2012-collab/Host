# Remitova billing and payments

## Currency model

Service and package catalog values use USD as the base currency. Public display uses KES on `.co.ke` and otherwise follows configured tenant/visitor currency where a supported exchange rate exists. Display conversion is not a settlement conversion: accepted proposals and issued invoices state the payable amount and currency.

## Client flow

1. A client requests a published service/package or submits a project brief.
2. Staff review the request and confirm scope, deliverables, milestones, taxes, payment currency and third-party costs in writing.
3. The order and invoice are created with the chosen currency and itemized tax lines.
4. Payment is submitted through a configured gateway or recorded by staff only after funds are independently verified.
5. `Remitova\\BillingService::recordPayment()` validates a positive finite amount, prevents overpayment, enforces reference idempotency and updates invoice/order state.
6. The payment event can notify customers through enabled email, SMS and WhatsApp channels; the receipt/invoice remains the source of truth.

## Operational controls

- Keep gateways disabled until credentials, webhook signatures, return URLs, currency support and refunds are tested.
- Store unique gateway references and retain an auditable record of actor, amount, currency and invoice.
- Do not record funds based solely on a customer screenshot or an unverified callback.
- A pending service order does not mean the service has been provisioned or accepted.
- Confirm refund/cancellation rights from the applicable written agreement and local law.
