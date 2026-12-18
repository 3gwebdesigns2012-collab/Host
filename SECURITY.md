# Remitova security notes

## Before production

This repository is an adaptation in progress, not a security certification. The Remitova route and provider code has not yet been booted or penetration-tested in this environment. Arrange an independent review before accepting payments or storing sensitive customer data.

The code includes Laravel CSRF protection for web forms, rate limits on public intake and API routes, role checks for the Remitova operations view, hashed API credential secrets, API scope checks, and inherited security-header middleware. These controls still require runtime verification in the deployment environment.

Payment gateway credentials, registrar/server credentials, webhook signing, provider secret encryption/rotation, detailed audit coverage and operational incident workflows are not production-ready. Provider records are seeded disabled; keep them disabled. Do not store live credentials in Git or expose them to browser-side JavaScript.

## Reporting a vulnerability

A dedicated Remitova security contact has not yet been configured. Set and publish a monitored security-reporting address before launch. Until then, do not send sensitive vulnerability details through public channels.
