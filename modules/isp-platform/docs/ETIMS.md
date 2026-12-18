# KRA eTIMS (OSC) integration

NetBill submits every tax invoice to the Kenya Revenue Authority's eTIMS through the **Online Sales Control (OSC) API** and stores the KRA receipt number and QR string that must be printed on the customer's copy.

## How a reseller switches it on

1. Onboard with KRA for OSC access (the eTIMS portal issues a *client id* and *client secret* per system) and register the sales device controller (SDC) / branch and the internet-service item code in the eTIMS portal.
2. Dashboard → **Invoices & VAT → KRA eTIMS**: choose *Sandbox* first, enter the SDC code and name, the OSC client id/secret, the registered item code/name, tick *Submit invoices to eTIMS* (and *Submit automatically*), then save.
3. Issue or settle invoices as usual. Each invoice row gets a **Submit to eTIMS** button; successful submissions show the KRA receipt number and the printable invoice shows the receipt number and QR string.

Secrets are encrypted with the application key (`resellers.etims_credentials_encrypted`) and never returned by the API; leaving the secret field blank keeps the stored one.

## What is sent

`POST {endpoint}/auth/token` (form): `grant_type=client_credentials`, `client_id`, `client_secret`, `signature = SHA-256(client_id + client_secret + reqtime)` with headers `reqtime` (`YmdHis`) and `reqip`. The bearer token is cached for 20 minutes per reseller.

`POST {endpoint}/sales/declaration` (JSON) with the invoice mapped to the OSC `declaration` object:

| OSC field | Source |
|---|---|
| `sdcId`, `sdcName` | eTIMS settings |
| `invoiceType` | `Cash Sale` when the invoice is paid, `Credit Sale` when issued/unpaid |
| `invoiceCategory` | `Tax Invoice` (configurable) |
| `trdInvcNo`, `trdInvcId` | invoice number (`INV-YYYYMM-0001`) |
| `trdInvcSdt` | issue date as `YmdHis` |
| `custTin`, `custName`, `custEmail`, `custMobile` | buyer snapshot; the customer PIN defaults to the configured walk-in PIN |
| `pmtType` | provider mapping (M-Pesa/Airtel/SnapCashPay → `04` mobile money, voucher/manual/cash → `01`) |
| `taxAmt`, `totTaxblAmt`, `totAmt`, `totCshrWt` | invoice totals as 2-decimal strings |
| `items[]` | one item per invoice line: sequence, description, registered item code, quantity, unit price, tax code (`A` standard, `B` when the reseller is not VAT registered), taxable amount, VAT, total |

A declaration is accepted when `resultCd` is `000`; `rcptNo` and `qrCode` are stored on the invoice (`etims_status = submitted`). Any other result code, an HTTP error or an unreachable endpoint is recorded as `etims_status = failed` with the KRA message in `etims_error` and an `invoice.etims_failed` audit event, and the invoice can be resubmitted from the dashboard or `POST /api/reseller/invoices/{id}/etims`. Submitted invoices are never declared twice (HTTP 409).

## Scheduling

`invoices:run --reminders` (every minute through the normal scheduler, also executed by `POST /api/system/scheduler`) issues invoices for new payments, logs dunning reminders and submits pending invoices for resellers with automatic submission enabled. Without `--reminders` nothing is sent to KRA.

## Endpoints

* `GET /api/reseller/billing/etims` – settings (secret-free) and counts by status.
* `PUT /api/reseller/billing/etims` – manager only; updates the profile and/or credentials.
* `POST /api/reseller/invoices/{id}/etims` – manager only; declares one invoice now (200 submitted, 502 rejected/unreachable, 409 disabled/incomplete/already submitted, 404 unknown).

## Adjusting to a newer OSC specification

Field names live in `App\Services\Billing\EtimsService::declarationPayload()` and the endpoints/tax/payment codes in the constants at the top of the same class. If KRA changes a field after onboarding, edit only that method; tests in `tests/Feature/EtimsTest.php` pin the current mapping with a faked OSC server.
