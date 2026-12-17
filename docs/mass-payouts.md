# Mass M-Pesa Sales Agent Payouts Guide (Part 47)

## Weekly Payout Workflow (`/admin/sales-agents/payouts`)
1. **Commission Maturation:** Pending commissions automatically move to `approved` (`commission_balance`) via `php artisan kad:sales-agents-auto-approve` (default 7-day hold) or manual admin approval at `/admin/sales-agents`.
2. **Eligibility Preview:** Active agents with `commission_balance >= payout_threshold_kes` (default **KES 1,000**) and a valid M-Pesa/phone number appear in the batch preview table. Optional KRA PIN enforcement can be toggled at `/admin/settings/sales-agents`.
3. **Supported Disbursement Gateways & Fallback:**
   - **IntaSend Bulk M-Pesa** (`intasend`)
   - **SnapCashPay Bulk M-Pesa** (`snapcashpay`)
   - **Safaricom Daraja B2C** (`mpesa_b2c`)
   - **Paystack Transfers** (`paystack`)
   - **Bank EFT / PesaLink** (`bank`)
   - Automatic fallback routing (`payout_gateway_fallback`) handles primary gateway outages, and failed payouts offer one-click **Retry Fallback**.
4. **Kenya 5% Withholding Tax (WHT):** Gross commission, 5% statutory WHT (`wht_amount`), and net disbursed amount (`amount`) are tracked per earning and per payout batch. Printable WHT tax receipts are available at `/portal/sales-agent/payouts/{payout}/receipt`, alongside full **KRA-ready CSV export** (`/admin/sales-agents/payouts/export.csv`).
5. **Multi-Channel Notifications:** Every paid agent receives the admin-configurable `sales_agent_payout` notification trigger across enabled **Email, SMS, and WhatsApp** channels (`/admin/settings/triggers`).
