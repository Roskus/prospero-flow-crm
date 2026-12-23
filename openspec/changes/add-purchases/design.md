# Design

## Context

- Sales already follow `Order` → `Invoice` → payments. `InvoiceService` issues and cancels invoices, registers payments, keeps the payment status up to date and provides `lineTotals()` and `settledAmount()`. `TransactionObserver` resolves currency and rate on every transaction and refreshes the invoices a transaction pays.
- An invoice payment is a single `transaction` row with `invoice_id` and `invoice_amount`. That is one-to-one, which can't hold one supplier payment that settles several supplier invoices.
- Real supplier documents show the shape of the problem. One order is billed as one invoice for the goods and another for the service or shipping fee. Neither invoice references the other; they only share the order reference the supplier assigned to the order (repeated as line reference on each invoice) and the dispatch number. Suppliers then collect one amount for invoices of several orders.
- `transaction` already has `supplier_id` and expense type. `Supplier` exists with its own permissions, routes and API.
- `product` has `quantity`, `cost` and `currency`, but nothing in the app changes stock today.
- Company settings are plain columns on `company`.
- Every query is scoped by `company_id`. Child tables reach the company through their parent's id.

## Goals / Non-Goals

**Goals:**
- A minimal purchase order that groups the supplier invoices of one order through the supplier's order reference.
- Supplier invoices with lines, totals, attachment and their own due date and balance.
- Optional, per-company stock and cost update when an invoice is confirmed, reversible on cancel.
- One payment that settles many invoices of a supplier across orders, with exact balances per invoice.
- Reuse the invoicing patterns (totals, currency, payment methods, cash account) so both sides behave alike.

**Non-Goals:**
- Planned lines, quantities or prices on the purchase order itself, and receiving against them (the order is only a header that groups invoices).
- Sending purchase orders to suppliers (PDF/email).
- Stock decrease on sales, a stock movements ledger, warehouses per branch, average cost (FIFO/weighted).
- A per-purchase or per-supplier "dropship" flag: companies whose goods never pass through stock turn off "Track stock".
- Credit notes or returns to suppliers.
- Partial-amount edits of a shared payment (delete and register again).
- Linking a purchase order to the sales order or customer it ships to (for drop-shipped orders the supplier portal shows the end-customer price; useful later for margin per sale).
- Importing supplier invoices from PDF (possible later; the attachment is stored for it).

## Decisions

### Tables
- `purchase` (the order): `id`, `company_id` (FK), `branch_id` (FK), `supplier_id` (FK), `reference` (string 50, nullable), `order_date` (date, not null), `currency` (3), `estimated_goods_amount` and `estimated_shipping_amount` (decimal 18,2, nullable), `status` (string 20: open/paid/cancelled), `notes` (text nullable), `created_by` (FK user), timestamps, soft deletes. Indexes: `(company_id, status)`, `(company_id, supplier_id, reference)`.
- `purchase_invoice`: `id`, `purchase_id` (FK), `supplier_invoice_number` (string 50), `issue_date`, `due_date` (nullable), `exchange_rate` (decimal 16,6), `subtotal`, `tax`, `total`, `paid_amount` (decimal 18,2, default 0), `status` (string 20), `stock_applied` (bool, default false), `confirmed_at` (nullable), `attachment` (nullable), `created_by`, timestamps, soft deletes. Indexes: `(purchase_id)`, `(status, due_date)`. No `company_id`: it is reached through `purchase`. Its currency is the order currency.
- `purchase_invoice_item`: `id`, `purchase_invoice_id` (FK cascade), `product_id` (nullable FK), `description`, `quantity` (decimal 12,3), `unit_cost`, `discount`, `tax`, `subtotal`, `tax_amount`, `total`, timestamps.
- `purchase_payment`: `id`, `transaction_id` (FK `transaction`, cascade), `purchase_invoice_id` (FK restrict), `amount` (decimal 18,2, in order currency), timestamps. Unique `(transaction_id, purchase_invoice_id)`.
- `company.track_stock` (boolean, default true) and `company.require_purchase_reference` (boolean, default true).

*Alternatives considered*:
- **One purchase = one invoice plus a shared reference.** Simpler tables, but the order would only be a convention; the order total, order status and the "pay this order" action would need ad-hoc grouping queries. Rejected after reviewing real documents.
- **Allocating payments to orders instead of invoices.** Rejected: each invoice has its own due date and is the legal document the supplier collects against, and a payment can also pay part of an order.
- **One transaction per invoice.** Rejected because the supplier charges one amount and the bank statement shows a single movement.

### Estimated amounts
The supplier usually quotes the goods total and an estimated shipping cost when the order is placed. The shipping invoice often comes in different, because handling gets added. The two estimates are kept as plain nullable columns on `purchase`, so the order page can compare estimated against invoiced. They are informative only: payments and balances always come from the invoices. Two fields instead of a single estimated total keep the shipping deviation visible, which is the figure that changes.

### Status
String constants as in `Invoice`. `Purchase\Invoice::DRAFT|CONFIRMED|PARTIALLY_PAID|PAID|CANCELLED`. `Purchase::OPEN|PAID|CANCELLED`; `paid` and `open` are recomputed by `PurchaseOrderService::refreshOrderStatus()` whenever an invoice changes status. Overdue is computed (`due_date < today && balance > 0 && status in [confirmed, partially_paid]`), not stored, so no scheduled job is needed. The list's "overdue" filter uses `whereHas('invoices', …)`.

### Uniqueness rules
MySQL has no partial unique index on "not cancelled", so both rules live in Form Requests:
- `reference` is unique per `(company, supplier)` among non-cancelled, non-deleted orders. It is required when `company.require_purchase_reference`.
- `supplier_invoice_number` is unique per supplier among non-cancelled, non-deleted invoices. It's checked through a join on `purchase` (company and supplier) and ignores the invoice being edited.

The composite indexes keep the lookups fast. A rare race is acceptable for manual data entry.

### Services

One service per entity: `PurchaseOrderService` (orders), `PurchaseInvoiceService` (invoices and their paid status), `PurchasePaymentService` (supplier payments) and `PurchaseStockService` (stock and cost on confirmation and cancellation). `ExchangeRateService::resolveRate()` gives the rate of an invoice or payment.
- `saveOrder(array $data, ?Purchase $purchase)`: creates or updates the order header. Changing supplier or currency is refused once any invoice is non-draft.
- `cancelOrder(Purchase $purchase)`: refuses if any invoice is confirmed, partially paid or paid, and cancels its drafts.
- `saveInvoice(Purchase $purchase, array $data, ?Purchase\Invoice $invoice)`: creates or updates a draft with lines in a DB transaction and computes totals with the invoice line-total rules (`InvoiceService::lineTotals()`, extracted to a shared helper if that reads better). It refuses on cancelled orders.
- `confirmInvoice(Purchase\Invoice $invoice)`: locks the invoice, checks it is a draft and sets status and `confirmed_at`. When `company.track_stock` is on, it increments `product.quantity` for each product line, sets `product.cost` to the converted net unit cost (last line wins) and marks `stock_applied`. It then refreshes the order status. All in one DB transaction.
- `cancelInvoice(Purchase\Invoice $invoice)`: refuses with allocations. When `stock_applied` is true it decrements the quantities, whatever the current setting. It does not touch cost. `product.quantity` is an unsigned integer, so the stock stops at zero instead of going negative. It then refreshes the order status.
- `registerPayment(Supplier $supplier, array $data)`: validates that all invoices are open, belong to the supplier and company and share one currency. It locks them, computes the payment amount (`round(Σ settled × invoiceRate / paymentRate, 2)`), resolves the account (cash fallback via `CashAccountService` for the first invoice's order branch), creates the expense `Transaction` with `supplier_id` and a name listing the invoice numbers, inserts the `purchase_payment` rows and refreshes each invoice and order.
- `refreshPaymentStatus(Purchase\Invoice $invoice)`: `paid_amount = Σ purchase_payment.amount` of non-deleted transactions, the status follows from it, and then it refreshes the order.

### Cost conversion
`net = unit_cost × (1 − discount/100)`. When `product.currency` differs from the order currency: `net × invoice.exchange_rate / companyRate(product.currency)`, using `ExchangeRateService` at confirmation time. If the company has no rate for the product currency, the cost is left unchanged (the stock still moves). This avoids blocking a confirmation.

### Transaction integration
- `TransactionObserver::deleted/restored/forceDeleted` also refresh the supplier invoices linked through `purchase_payment`. Soft-deleted transactions are excluded in `refreshPaymentStatus`.
- `TransactionObserver::updating` rejects changes to `amount`, `currency`, `exchange_rate` and `supplier_id` when the transaction has allocations. Enforcing it in the observer covers every entry point; the transaction Form Requests, web and API, add the user-facing validation message.
- Relations: `Transaction::purchaseInvoices()` (belongsToMany via `purchase_payment` with pivot `amount`), `Purchase::invoices()`, `Purchase::supplier()`, `Purchase::branch()`, `Purchase\Invoice::purchase()`, `Purchase\Invoice::items()`, `Purchase\Invoice::payments()`, `Supplier::purchases()`.

### HTTP
- Controllers under `app/Http/Controllers/Purchase/`: order index/create/save/show/update/cancel/delete; invoice create/save/show/update/confirm/cancel/delete/attachment; and `PurchasePaymentController` (create/save). Routes go in `routes/module/purchase.php` with `->can(...)`, the same as `routes/module/invoice.php`. Web paths follow the existing modules: `/purchase/{action}/{id}`, `/purchase/invoice/{action}/{id}` and `/purchase/payment/{action}/{supplier}`, where the form to edit is `GET .../update/{id}`. The order is resolved inside the active company.
- Form Requests: `PurchaseSaveRequest`, `PurchaseInvoiceSaveRequest`, `PurchasePaymentRequest` (array rules, the same as their siblings).
- API controllers under `app/Http/Controllers/Api/Purchase/` with `#[OAT\...]` attributes and the `auth:api` middleware:
  - `GET/POST /api/purchase`
  - `GET/PUT/DELETE /api/purchase/{id}`
  - `POST /api/purchase/{id}/cancel`
  - `POST /api/purchase/invoice` (the order goes in `purchase_id`, as `order_id` does for order items)
  - `GET/PUT/DELETE /api/purchase/invoice/{id}`
  - `POST /api/purchase/invoice/{id}/confirm|cancel`
  - `POST /api/purchase/payment`

  Every path follows `/purchase[/invoice|/payment][/{id}][/action]`, without hyphens; `{id}` only matches numbers.
  Lifecycle violations answer 409.
- Attachments are stored on the private disk under `purchases/{company_id}/` and served through a controller that checks company and permission.
- Menu entry "Purchases" with `@can('read purchase')`. The supplier show page gets a purchases tab and a "Register payment" button.

### Permissions
New rows in `PermissionSeeder` for SuperAdmin, CompanyAdmin and Accountant, deployed to existing databases the same way the invoice permissions were.

## Risks / Trade-offs

- **The order is only a header** → it can't be compared against what was ordered. That's accepted to keep data entry minimal; lines can be added to the order later without changing invoices.
- **Stock without sales decrement** → purchases only add stock until sales are wired. Companies whose goods go straight to the customer turn tracking off.
- **Cost overwritten by last purchase** → simple and predictable, not an average.
- **Turning off tracking after confirmations** → `stock_applied` per invoice keeps the cancel reversal correct.
- **Shared payments can't be partially edited** → users delete and re-register. In exchange, allocations always add up exactly to the transaction amount.
- **Rounding across currencies** → the payment amount is derived from settled amounts, so each invoice balance is exact in its own currency.
- **Validation-level uniqueness** → small race window, acceptable for manual entry.
- **Integer stock** → `product.quantity` is an unsigned integer: fractional quantities of product lines add their whole part to the stock, and a cancellation never takes the stock below zero.
- **API derived fields** → supplier invoices are returned with `amount_due` and `is_past_due`, computed on the fly.
