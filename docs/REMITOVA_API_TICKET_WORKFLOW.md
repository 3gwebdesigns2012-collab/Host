# RemitOva API ticket workflow

The RemitOva API supports ticket conversation reads and replies with explicit scopes:

- `GET /api/v1/remitova/tickets` — paginated ticket list; `tickets:read`.
- `GET /api/v1/remitova/tickets/{id}` — one ticket and its conversation; `tickets:read`.
- `POST /api/v1/remitova/tickets/{id}/reply` — append a reply; `tickets:write`. Send JSON `{ "message": "...", "idempotency_key": "<UUID>" }`.
- `POST /api/v1/remitova/tickets` — open a ticket; `tickets:write`. Requires `idempotency_key` as a UUID in the JSON body or the `Idempotency-Key` header.

Client credentials can access only tickets owned by their API user. Tenant staff can read/reply only within their tenant; global super administrators retain cross-tenant access. Closed tickets cannot receive replies. Replies append to the existing JSON thread, update `last_reply_at`, and set status to `customer_reply` for client replies or `in_progress` for staff replies. Reusing the same UUID on the same ticket returns `already_recorded` and does not duplicate the message, audit event, or notification. The thread history is not overwritten if invalid JSON is encountered.

Replies are audited. Customer replies notify tenant administrators in-app; staff replies notify the ticket owner in-app where an owner exists. Opening a ticket stores a unique request UUID and a canonical payload hash in the same transaction as the ticket and `api.ticket.created` audit event. An exact retry returns the original ticket with HTTP 200 and `replayed: true`; a reused key with a different payload, API user, or tenant returns HTTP 409 without exposing the ticket. Ticket-open notification dispatch occurs only on the initial successful request. These endpoints do not add attachments, SLA escalation, or ticket merge.

Feature coverage: `tests/Feature/RemitovaApiTicketWorkflowTest.php` and `tests/Feature/RemitovaApiTicketCreationIdempotencyTest.php`. PHP/Composer are unavailable in the current environment; run these tests in CI before release.
