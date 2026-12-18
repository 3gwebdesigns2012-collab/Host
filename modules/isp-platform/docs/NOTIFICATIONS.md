# Notifications: templates, SMS and WhatsApp

Every customer-facing message (payment receipt, voucher delivery, expiry reminder, suspension notice, welcome/login details) is rendered from a **template** and sent over the channels a reseller has enabled: **SMS** (Vertext / Africa's Talking, see the SMS console) and **WhatsApp** (Meta Cloud API or Africa's Talking WhatsApp). Every attempt is written to the same SMS ledger (`sms_logs`), so the dashboard's "Recent SMS ledger" shows WhatsApp rows too (`type = whatsapp`).

## Templates

Defaults live in `App\Services\Notifications\TemplateCatalog`; a reseller row in `notification_templates` overrides one event (partial patches keep the other fields). Placeholders are `{{name}}`-style and filled from the event's variables plus the shared `business`, `support_phone` (Billing settings) and `portal_url`. Unknown placeholders are removed so no braces reach a customer. An **empty WhatsApp body falls back to the SMS body**; a template can be switched off entirely (`enabled=false`) — nothing is sent for that event then.

| Event | When | Placeholders |
|---|---|---|
| `payment_receipt` | after a succeeded payment (STK, Paybill/Till match, voucher redemption, manual settlement) | name, package, amount, reference, expires_at |
| `voucher_issued` | agent issues a voucher directly to a customer number (`deliver_to`) | code, package, validity, expires_at |
| `session_expiry_reminder` | 60 and 10 minutes before a paid session ends | name, package, minutes, expires_at |
| `suspension_notice` | a bundle expires without a follow-up purchase | name, package |
| `subscription_renewal_reminder` | three days before a bundle of seven days or more (monthly / PPPoE plans) ends | name, package, expires_at, portal_url |
| `welcome` | a team member shares hotspot login details | name, username, password, package, expires_at |
| `loyalty_bonus` | a loyalty rule on the package fires: the customer's Nth purchase of that package adds bonus minutes to the live bundle (`platform:reconcile`) | name, package, bonus_minutes, expires_at |

## WhatsApp channel

Settings are stored encrypted in `sms_provider_settings` under the scope `whatsapp:reseller:{id}` (or `whatsapp:platform` for a platform-wide fallback) — a separate scope from the SMS sender, so the SMS console's "active sender" never sees it.

- **Meta Cloud API** (`whatsapp_meta`): permanent `access_token` + `phone_number_id`. Free-form `text` messages are only accepted by Meta inside the 24-hour customer-service window; for business-initiated notifications enter an approved **template name** (+ language and the variable order, default `name,package,amount`). Messages are then sent as `type=template` with body parameters filled from the event variables in that order.
- **Africa's Talking** (`whatsapp_africastalking`): `api_key`, `username`, `wa_number` (the WhatsApp business number) → `POST https://chat.africastalking.com/whatsapp/message/send`.

`POST /api/reseller/whatsapp/test` sends a test message to one number and reports per-recipient status; failures are stored in the ledger with the provider's error text.

## Automatic sweeps (`notifications:run`)

Run every minute by the cron endpoint (`POST /api/system/scheduler` now reports `notifications_exit` too) and also available standalone. Every subject is claimed in `notification_log` (unique per reseller/event/subject) before sending, so passes are idempotent and a crash never double-sends:

| Step | Who gets it | Trigger |
|---|---|---|
| `payment_receipt` | the client who paid | succeeded payment of the last 24 h without a receipt yet — covers STK callbacks, Paybill/Till statement matches, voucher redemptions and manual settlements alike |
| `session_expiry_reminder` | clients with a live session | `paid_until` inside the T-60 min window (50–70 min) and the T-10 min window (6–14 min); wide windows so a once-a-minute cron never misses a session |
| `suspension_notice` | clients whose session just ended | session revoked/expired with `paid_until` in the last hour and a succeeded payment behind it (the reconcile pass marks them) |
| `subscription_renewal_reminder` | clients on a plan of 7+ days | active session whose package validity is ≥ 10 080 minutes and whose `paid_until` falls in 66–78 hours from now; once per session (`notification_log.subject = session:{id}:renewal`); counted as `renewals` in the command output |
| due campaigns | audience of the campaign | `sms_campaigns.scheduled_at` reached (or immediate) |

Receipts are only produced for resellers in `trial`/`active` status and clients with a valid phone number; a template switched off records `status = skipped` in `notification_log` instead of sending.

## Campaigns (bulk / scheduled)

`POST /api/reseller/campaigns` (manager) takes `{name, message, audience, channels: sms|whatsapp|both, scheduled_at?}`; without `scheduled_at` the campaign is delivered immediately, otherwise the sweep picks it up when the time is reached. Audiences: `all` (clients with a phone), `active` (live paid session), `expiring` (live session ending within 24 h), `expired` (ended within 7 days, no live session), `inactive` (never bought). `GET /api/reseller/campaigns/audience?audience=…` previews the recipient count. The monthly SMS plan limit is checked before sending (a blocked campaign ends as `failed` with the reason); delivery is counted from the SMS ledger, so `sent_count`/`failed_count` cover both channels and the status ends as `done`, `partial` or `failed`. Campaign messages are sent exactly as written (one text for the whole audience) — personalised per-customer texts are what the templates above are for. Scheduled campaigns can be cancelled until they start.

## API

| Method & path | Who | Purpose |
|---|---|---|
| `GET /api/reseller/notifications/templates` | member | merged templates (override or default) with `customized` flag |
| `PUT /api/reseller/notifications/templates/{event}` | manager | `{enabled?, sms_body?, whatsapp_body?}` |
| `POST /api/reseller/notifications/templates/{event}/reset` | manager | delete the override |
| `POST /api/reseller/notifications/preview` | member | render bodies with sample values |
| `GET/PUT /api/reseller/whatsapp/settings` | member / manager | channel settings (secrets never returned) |
| `POST /api/reseller/whatsapp/test` | operator | send a test message |
| `GET/PUT /api/admin/whatsapp/settings` | main admin | platform fallback channel |
| `POST /api/reseller/vouchers` with `deliver_to` | operator | issue **one** voucher and deliver it (SMS + WhatsApp) |
| `GET /api/reseller/campaigns` | member | list campaigns with counts and audience labels |
| `GET /api/reseller/campaigns/audience?audience=` | member | recipient count preview |
| `POST /api/reseller/campaigns` | manager | create (immediate or scheduled) |
| `POST /api/reseller/campaigns/{id}/cancel` | manager | cancel a campaign that has not started |

Delivery result shape: `{"status":"sent|failed|skipped","channels":{"sms":{"status":"sent","provider":"africas_talking"},"whatsapp":{"status":"sent","provider":"whatsapp_meta","sent":1,"failed":0}}}`. A voucher is always returned in the response even when delivery fails, so the agent can relay the code manually.
