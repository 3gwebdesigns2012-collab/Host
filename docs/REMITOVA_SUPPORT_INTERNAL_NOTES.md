# RemitOva internal support notes

Administrators can add an internal note from the Operations → Support ticket form by selecting **Internal note** before saving. The note is appended to the existing ticket thread with `role=internal`, audited as `ticket.internal_note_added`, and does not update the customer-facing reply timestamp or trigger the customer reply notification. Staff can view it with an amber label.

All customer conversation renderers (Support portal and Hosting workspace) omit internal messages. API ticket list/detail responses likewise include internal messages only for staff credentials; customer credentials see the rest of their own ticket conversation. The ticket ownership and tenant checks still apply. If existing thread JSON is malformed, ticket updates fail rather than replacing the history.

Feature coverage: `tests/Feature/RemitovaSupportTicketReplyTest.php` and `tests/Feature/RemitovaApiTicketWorkflowTest.php`. PHP/Composer are unavailable in the current environment; run these tests in CI before release.
