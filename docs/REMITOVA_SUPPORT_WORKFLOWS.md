# RemitOva support conversation replies

Signed-in customers can reply to their own open, in-progress, customer-reply, or resolved ticket from the Support portal. Replies are appended to the existing JSON conversation with `role=customer`, the ticket moves to `customer_reply`, and `last_reply_at` / `updated_at` are refreshed. Closed tickets are read-only; customers must open a new ticket to continue after closure.

The reply route requires authentication, validates a UUID idempotency key, and scopes the locked ticket by both owner and active tenant. A retried POST with the same key is a no-op, so it does not append another message, audit event, or staff notification. Malformed existing conversation JSON fails closed rather than overwriting history. The reply is audited and creates an in-app support notification for administrators belonging to that tenant only. The portal escapes message text when rendering it.

Operations: review updated conversations in **Admin → RemitOva Operations → Support**. A customer reply is not an email or SMS and does not itself close the ticket; staff should respond through the existing admin ticket action and set an appropriate status. No SLA timers, automatic escalation, ticket merge, attachments, or email piping are included in this increment.

Feature coverage: `tests/Feature/RemitovaSupportTicketReplyTest.php`. PHP/Composer are unavailable in the current environment, so run the feature suite in CI before release.
