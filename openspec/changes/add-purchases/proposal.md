# Proposal

## Why

The CRM covers the sales side (orders, invoices, customer payments), but it has no way to record what the company buys. Suppliers often bill a single order in several invoices (for example one for the goods and another for the shipping or service fee), and the invoices themselves don't reference each other: only the order reference the supplier assigned when the order was placed ties them together. Suppliers then charge one payment for several invoices, often from different orders. Today none of this can be loaded, purchases don't move product stock or cost, and paying a supplier means typing a loose expense with nothing to tie it to.

## What Changes

- New **purchase orders**: a deliberately simple record of an order placed with a supplier. It has the supplier, branch, a required order date, currency, notes, optional **estimated goods and shipping amounts** (as quoted by the supplier, compared with what is finally invoiced) and a **reference** (the order reference shown by the supplier, which it repeats as line reference on each invoice). The reference is required by default; each company can make it optional with a new setting, **Require purchase reference**.
- New **supplier invoices** inside each purchase order: one or more per order. Each has the supplier's invoice number, issue and due dates, exchange rate, an attachment (PDF or image of the original), and lines. A line is either a product or free text (shipping, service fees), with quantity, unit cost, discount and tax.
- Supplier invoice lifecycle: draft (editable) → confirmed → partially paid → paid, plus cancelled. A purchase order is open until all its invoices are paid, and can be cancelled while none of its invoices is confirmed.
- New company setting **Track stock** (on by default). When it's on, confirming a supplier invoice adds the product lines' quantities to product stock and sets product cost to the last purchase cost, and cancelling the invoice takes the stock back out. When it's off (for example companies whose suppliers ship directly to the end customer), products are never touched.
- New **supplier payments**: one payment (an expense transaction) settles one or more open supplier invoices of the same supplier, from one or several purchase orders, with a separate amount for each. Invoice balance and status, and the status of their orders, follow every change to their payments. An invoice is overdue when its due date has passed and it still has a balance.
- Web screens: purchase order list with filters (supplier, branch, reference, status, dates, overdue), order page with its invoices, invoice create/edit/show pages, and a "Register payment" form opened from an invoice, an order or a supplier that lists the supplier's open invoices.
- REST API for purchase orders, supplier invoices and supplier payments, following the existing API conventions.
- New permissions: `create purchase`, `read purchase`, `update purchase`, `delete purchase`, `pay purchase`.

## Capabilities

### New Capabilities

- `purchases`: purchase orders with their reference, the supplier invoices loaded into them, their lines, totals, lifecycle and permissions, and the effect of confirmed invoices on product stock and cost under the company "Track stock" setting.
- `purchase-payments`: paying suppliers with expense transactions that settle one or more supplier invoices of the same supplier across orders, and the resulting balance, status and overdue state of each invoice and order.

### Modified Capabilities

- (none)

## Impact

- **Database**: new tables `purchase`, `purchase_invoice`, `purchase_invoice_item`, `purchase_payment` (allocation of a transaction to supplier invoices), and new columns `company.track_stock` and `company.require_purchase_reference`.
- **Models/Services**: new `Purchase`, `Purchase\Invoice`, `Purchase\InvoiceItem` and one service per entity: `PurchaseOrderService`, `PurchaseInvoiceService`, `PurchasePaymentService` and `PurchaseStockService`. `TransactionObserver` also refreshes the supplier invoices its transaction pays.
- **HTTP**: new web routes module `routes/module/purchase.php` with its controllers and Form Requests, API endpoints under `/api/purchase`, `/api/purchase/invoice` and `/api/purchase/payment` with OAT attributes, plus a menu entry.
- **Company form**: "Track stock" and "Require purchase reference" toggles.
- **Permissions**: `PermissionSeeder` gets the new permissions for SuperAdmin, CompanyAdmin and Accountant.
- **Translations**: new keys in every locale catalog under `lang/`.
- **Tests**: feature tests for orders and invoices, stock, payments across several invoices and orders, company scoping and the API.
