# RemitOva invoice reminders

RemitOva records one in-app notification for each unpaid invoice reminder stage. Stages are `due_soon` (due in the next three calendar days), `due_today`, `overdue_3_days`, and `overdue_7_days`. The seven-day stage supersedes the three-day stage if the daily task was not run during the earlier window. An invoice is eligible only while its status is `sent`, `due`, `unpaid`, `partial`, or `overdue` and its remaining amount is greater than one cent.

## Installation and operation

1. Apply Laravel migrations, including `2026_12_16_000026_create_remitova_invoice_reminders.php`.
2. Keep the Laravel scheduler running (`php artisan schedule:run` each minute, or the deployment's supported scheduler service). `remitova:invoice-reminders` is scheduled daily at 09:00 in the application timezone.
3. For an operator-initiated catch-up, run `php artisan remitova:invoice-reminders`. Running it more than once is safe: the unique invoice/stage key prevents duplicate in-app notifications.
4. Review records in `remitova_invoice_reminders` alongside the user's billing notifications if investigating delivery. The durable row records tenant, invoice, user, stage, and creation/send time. No card is charged and no invoice status or late fee is changed by this task.

The reminder currently uses in-app notifications only. `delivery_status` records whether the notification was sent or suppressed by the customer's in-app notification preference; a suppressed stage is not silently retried on every cron run. Email/SMS delivery, customer-configurable dunning schedules, late fees, and gateway retry policies are explicitly outside this increment and must not be represented as active features until separately implemented and tested. This increment has feature tests in `tests/Feature/RemitovaInvoiceReminderTest.php`; this environment lacks PHP/Composer, so execute those tests in the project's PHP CI environment before release.
