# Sales Agent Verification Gate & Payout Cycles (`Part 64 & 67`)

Configured per tenant in `agent_payout_settings` via **`/admin/settings/agents`**.

## Verification Gate (`/portal/sales-agent/verify`, alias `/sales-agent/verify`)
- New `sales_agent` accounts start with `verification_gate_status = unverified`.
- Until verified (when `verification_fee_required = true`), a prominent warning banner highlights the **refundable verification deposit** and flags locked navigation tabs (Referrals, Earnings, Payouts, Banners).
- Submitting the 8-step wizard records KYC details/files (`storage/app/private/agent-kyc/{agentId}`), logs a `transactions` row with `fee_type = sales_agent_verification_fee`, and **immediately credits 100% of the deposit into `agent_wallets`**.
- When `auto_approve_after_verification = true`, the agent is unlocked immediately; otherwise admins approve at `/admin/settings/agents`.

## First-Login Security OTP
- Auto-created accounts with `must_confirm_otp_on_first_login = true` are routed by `TrackReferralAndPasswordPolicyMiddleware` to `/account/first-login-otp` before changing their temporary password (`/account/force-password`).

## Per-Country Payout Schedules (22 Markets)
- Cycles: `weekly`, `biweekly`, `monthly`, or `custom` (every X days), with exact day-of-week/day-of-month, payout time, and IANA timezone.
- Examples seeded by `AgentPayoutSettingsSeeder`:
  - **KE:** 100 KES deposit · 1,000 KES min withdrawal · Weekly Friday · 5% WHT
  - **UG:** 3,000 UGX · 30,000 UGX min · Weekly Friday · 6% WHT
  - **TZ:** 2,000 TZS · 20,000 TZS min · Biweekly Friday · 10% WHT
  - **RW:** 1,500 RWF · 10,000 RWF min · Monthly 1st · 15% WHT
  - **ZA:** 15 ZAR · 150 ZAR min · Biweekly Friday · 0% WHT
  - **NG:** 1,500 NGN · 15,000 NGN min · Weekly Friday · 10% WHT
