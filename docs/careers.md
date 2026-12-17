# Careers and Hiring Workflows

Employment applications are free across all tenants and roles. Application fees, payment gateways, per-job fee overrides, and fee-waiver codes are retired; historical fee columns and receipt pages remain only to preserve older records. A migration disables stored tenant fees, deactivates old waiver codes, and clears per-job overrides.

## Current workflow

- Public job listings and role details: `/careers` and `/careers/{slug}`.
- Six-step application flow: `/careers/{slug}/apply` (candidate details, CV upload and optional parsing, cover letter, screening questions, optional referral attribution, review and submit).
- Drafts can be saved for up to 14 days; they no longer track fee-payment abandonment.
- Applicants receive a tracking code and can follow progress at `/careers/track`.
- Public hiring policy and FAQ: `/careers/fee-policy` and `/careers/fee-faq`.
- Hiring teams manage jobs and applications in the admin careers workspace. Applicant fee controls and waiver-code management have been removed.
- Optional services referral-partner onboarding is separate from employment. Any partner verification requirements are administered under Agent Settings, not the Careers settings page.
- Offer letters and e-signature remain available at `/careers/applications/{code}/offer`.
- Privacy export and deletion remain available from the admin applications workspace.

Historical application payment and refund records are retained for audit/receipt purposes. Legacy payment-completion callbacks do not make new employment applications payable.
