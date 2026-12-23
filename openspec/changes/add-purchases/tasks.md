# Tasks

## 1. Database and models

- [x] 1.1 Migration adding `company.track_stock` and `company.require_purchase_reference` (booleans, default true); add them to `Company::$fillable` and casts. Verify: `php artisan migrate` runs and existing companies read both as true.
- [x] 1.2 Migrations creating `purchase`, `purchase_invoice`, `purchase_invoice_item` and `purchase_payment` with the columns, FKs and indexes from design.md. Verify: `php artisan migrate` and a rollback of those steps both run cleanly.
- [x] 1.3 Models `Purchase` (status constants, `ofCompany` scope, totals/balance accessors, relations), `Purchase\Invoice` (status constants, `isOverdue()`, `balance()`, relations), `Purchase\InvoiceItem`, plus `Supplier::purchases()` and `Transaction::purchaseInvoices()` (pivot `amount`). Factories with `draft`/`confirmed` states. Verify: a feature test builds an order with two confirmed invoices through factories.

## 2. Orders, invoices and stock

- [x] 2.1 `PurchaseOrderService::saveOrder()` and `cancelOrder()` (refuse with non-draft invoices, cancel drafts), plus the estimated total and invoiced difference accessors on `Purchase`. Verify: tests for saving, estimate 12.10 + 9.08 vs invoiced 12.10 + 10.50 gives difference 1.42, cancelling with only drafts, and the refusal with a confirmed invoice.
- [x] 2.2 `PurchaseInvoiceService::saveInvoice()` with lines and totals, refusing cancelled orders and non-draft invoices. Verify: tests that 1 × 22.00 at 45% gives 12.10, that 10 × 5.00 at 10% + 21% tax gives 45.00 / 9.45 / 54.45, and that the order total sums both invoices.
- [x] 2.3 `PurchaseInvoiceService::confirmInvoice()` and `PurchaseStockService` with stock increment, cost update (conversion, last line wins, missing rate leaves cost) and `stock_applied`, honoring `company.track_stock`. Verify: tests for tracking on, tracking off, cost in same and other currency, and free-text lines ignored.
- [x] 2.4 `PurchaseInvoiceService::cancelInvoice()` refusing invoices with payments and reverting stock only when `stock_applied`. Verify: tests for cancel after stock, cancel of an invoice confirmed without tracking, and refusal with a payment.
- [x] 2.5 `refreshOrderStatus()` (open/paid). Verify: test that an order becomes paid when its last invoice is paid and open again when a payment is deleted.

## 3. Supplier payments

- [x] 3.1 `PurchasePaymentService::register()`: one expense transaction and the `purchase_payment` rows; same supplier, company and currency; open invoices; amount ≤ balance; derived payment amount; account rules and cash fallback. Verify: tests for two invoices of one order (21.18, invoices and order paid), invoices of two orders in one payment, different suppliers rejected, above-balance rejected, USD paid in ARS (60000), transfer without account rejected, cash fallback.
- [x] 3.2 `refreshPaymentStatus()` and the `TransactionObserver` hooks (delete/restore/force delete) that refresh linked invoices and orders. Verify: test that deleting a payment shared across two orders restores every balance and status.
- [x] 3.3 Block edits of amount, currency, exchange rate and supplier on transactions with allocations (observer plus transaction Form Requests, web and API). Verify: test that editing the amount is rejected and editing the reference succeeds.

## 4. Permissions and settings

- [x] 4.1 Add `create/read/update/delete purchase` and `pay purchase` to `PermissionSeeder` for SuperAdmin, CompanyAdmin and Accountant, and deploy them to existing databases. Verify: test that an accountant has them and a seller has none.
- [x] 4.2 "Track stock" and "Require purchase reference" toggles in the company form (request, controller, view). Verify: feature test that a company administrator turns each off and it is saved.

## 5. Web UI

- [x] 5.1 `routes/module/purchase.php` (registered in `routes/web.php`): order routes (index, create, save, show, update, cancel, delete), nested invoice routes (create, save with "Save and confirm", show, update, confirm, cancel, delete, attachment), and payment create/save, each with `->can()`. Verify: feature tests for permissions and company scoping (404 for another company).
- [x] 5.2 `PurchaseSaveRequest` (required order date not after today, optional estimated goods/shipping amounts ≥ 0, company-scoped supplier and branch, currency with rate, reference required by setting and unique per supplier among non-cancelled orders) and `PurchaseInvoiceSaveRequest` (invoice number unique per supplier among non-cancelled invoices, due ≥ issue, lines with product or description, company-scoped products). Verify: validation tests for each scenario in the purchases spec.
- [x] 5.3 Blade views: order list with filters (supplier, branch, reference search, status, dates, overdue badge); order page with header, invoices, totals, estimated vs invoiced total and difference (only when estimates exist), company-currency equivalent and actions; invoice form with dynamic product/free-text lines and live totals; invoice page with lines, payments and attachment. Verify: feature tests assert key values render; manual browser check.
- [x] 5.4 Private attachment storage (`purchases/{company_id}/`) and download controller. Verify: test that the owner company downloads it and another company gets 404.
- [x] 5.5 `PurchasePaymentRequest`, `PurchasePaymentController` and the "Register payment" form listing the supplier's open invoices grouped by order reference, preselected from the invoice or order it was opened from and reachable from the supplier page. Verify: feature test posting one payment over invoices of two orders; the action is hidden without `pay purchase`.
- [x] 5.6 Menu entry "Purchases" (`@can('read purchase')`), plus a purchases tab and payment action on the supplier page. Verify: feature test that the menu shows the entry for an accountant and hides it for a seller.

## 6. API

- [x] 6.1 API controllers with `#[OAT\...]` attributes for purchase orders and supplier invoices (CRUD, confirm, cancel), with 409 on lifecycle violations. Verify: API feature tests for 201 invoice create, 409 update of a confirmed invoice, and company scoping.
- [x] 6.2 `POST /api/purchase/payment`, and invoice/order responses that include payments, balance and status. Verify: API feature test registering a payment over invoices of two orders.

## 7. Translations and wrap-up

- [x] 7.1 Add all new UI strings to every catalog in `lang/*.json` (en and es first, keys sorted). Verify: the locale consistency tests pass with no missing key.
- [x] 7.2 Run `vendor/bin/pint --dirty --format agent`, PHPStan on the new code and `php artisan test --compact` for the new test files. Verify: all green.
- [x] 7.3 Bump `APP_VERSION` in `version.php` for the commit. Verify: the version changed in the diff.

## Workflow follow-up

- Review the diff with the user before committing (no commit without approval).
- After merge, archive the change with `/opsx:archive`.
