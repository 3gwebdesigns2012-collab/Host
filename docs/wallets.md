# Referral Partner Wallet and Ledger

## Records and controls

The partner wallet and transaction ledger record commission credits, withdrawals, adjustments, reversals, and related audit metadata. Use the ledger as the source of truth for balance history; do not edit balances directly in the database.

## Partner access

- The wallet is available to authorized referral partners through `/portal/sales-agent/wallet`.
- Withdrawal requests are subject to the configured verification gate, wallet status, KYC requirements, optional 2FA, thresholds, fees, tax settings, and enabled payment methods.
- Statement and CSV exports may be available according to the deployed route configuration.
- Wallet use for service purchases or credits must not be assumed unless explicitly enabled in the current product and tenant configuration.

## Administration

Authorized administrators can review wallet liabilities, search transactions, make audited adjustments, freeze or unfreeze accounts, and reverse eligible transactions. Support roles are restricted from financial wallet controls. Verify payout-provider credentials and callback handling in staging before enabling live payouts.
