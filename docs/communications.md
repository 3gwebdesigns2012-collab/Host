# Remitova customer communications

## Channels and ownership

The communication seeders provide tenant-branded email, SMS and WhatsApp templates. `NotificationTriggersSeeder` owns event-key copy and channel switches; `EmailTemplatesSeeder`, `SmsTemplatesSeeder` and `WhatsappTemplatesSeeder` own channel templates. Keep all of them aligned when adding or changing a customer event.

## Current event families

- Registration and account verification/security
- Project brief receipt and status updates
- Service order receipt and status updates
- Invoice/payment confirmation and plan status
- Domain assistance requests
- Support ticket receipt and staff replies
- Referral partner and recruitment events

## Safe message design

Messages should identify Remitova, describe the actual status without promising unconfirmed delivery, use the verified customer/account reference, provide a secure relative or tenant URL, and avoid credentials, OTP disclosure beyond the intended verification message, payment secrets or sensitive project attachments. Use clear currency codes for amounts.

Retired marketplace event rows remain disabled for compatibility and audit. Do not reactivate them or reuse archived customer copy. Test channel preferences, opt-out/consent, placeholder coverage, provider failure behavior and tenant branding before enabling production delivery.
