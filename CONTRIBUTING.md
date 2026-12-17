# Contributing to Remitova

Thanks for improving Remitova, a digital-services and business-operations platform.

## Before changing code

1. Identify the customer or operations workflow the change supports.
2. Reuse and adapt existing components where they fit; do not re-enable retired automotive workflows.
3. Check tenant isolation, account roles, currency behavior, notification content and provider activation state.

## Development

- Use the project's Laravel/PHP style and keep changes narrowly scoped.
- Validate request input and authorize state-changing operations.
- Add a migration for schema changes and make seeders safe to run repeatedly.
- Keep prices in USD at catalog base; test `.co.ke` KES display and invoice currency separately.
- Update email, SMS and WhatsApp templates together when a customer event changes.
- Keep providers disabled until sandbox and production callback paths have been reviewed.

## Verification

Run the relevant PHPUnit tests, migration/seeder checks and `git diff --check` where the environment supports them. Include test results and disclose anything that could not be executed. Do not claim an integration is live solely because configuration UI exists.
