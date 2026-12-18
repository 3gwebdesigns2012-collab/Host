# RemitOva API client reads

`GET /api/v1/remitova/clients` and `GET /api/v1/remitova/clients/{id}` require the `clients:read` scope. The collection endpoint returns a paginated, secret-free projection containing only client ID, name, email, role, status, and creation time. It accepts optional `search` (name/email, maximum 100 characters), `status`, and `per_page` (1–100; default 20) filters.

Visibility rules are strict:

- A non-admin credential can list only its own client account.
- Tenant admins can list customer/organization accounts in their tenant, not other tenants or staff users.
- Global super-admin credentials may list client accounts across tenants.
- The single-record endpoint follows the same ownership and tenant visibility model.

Soft-deleted user records are excluded. The read endpoints do not return passwords, credential hashes, API secrets, KYC files, phone numbers, addresses, or other profile data. Use the returned IDs with other separately scoped API operations only where their scopes permit it.

## Contact updates

`PATCH /api/v1/remitova/clients/{id}` requires `clients:write`. The client may update their own `name`, `phone`, and `whatsapp_number`; tenant admins may update those same fields for clients inside their tenant, and global super-admins retain cross-tenant access. Email, password, role, status, tenant assignment, and verification fields are explicitly rejected. Values are updated in a transaction with an `api.client.contact_updated` audit entry recording changed field names only. Repeating an unchanged patch makes no additional audit entry.

Feature coverage: `tests/Feature/RemitovaApiClientReadTest.php` and `tests/Feature/RemitovaApiClientUpdateTest.php`. Run these in PHP/Composer-enabled CI before release.
