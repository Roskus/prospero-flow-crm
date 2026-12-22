# Spec Delta

## Purpose

Lets a company record the orders it places with its suppliers, load each supplier invoice it receives for them, and, when the company tracks stock, have confirmed invoices add to product stock and update product cost.

## ADDED Requirements

### Requirement: Purchase order data
A purchase order SHALL belong to the active company and one of its branches. It SHALL reference a supplier of the company and SHALL have a required order date (prefilled with today on the form, not later than today), a currency (default the company currency, limited to currencies with a rate in the company), an optional reference and optional notes.

#### Scenario: Order saved
- **WHEN** a user saves a purchase order of supplier "Acme" with reference "PO-0037" and order date 2026-12-20
- **THEN** the order is saved as open in the active company with those values

#### Scenario: Order without date
- **WHEN** a user saves a purchase order without an order date
- **THEN** the order is not saved and a validation error is shown on the order date

#### Scenario: Order date in the future
- **WHEN** today is 2026-12-22 and a user saves a purchase order dated 2026-12-30
- **THEN** the order is not saved and a validation error is shown on the order date

#### Scenario: Supplier of another company
- **WHEN** a user saves a purchase order that references a supplier of another company
- **THEN** the order is not saved and a validation error is shown on the supplier

### Requirement: Estimated order amounts
A purchase order SHALL accept an optional estimated goods amount and an optional estimated shipping amount, both zero or more in the order currency, editable while the order is open. Its estimated total SHALL be their sum. They SHALL NOT affect invoices, payments, balances or status. The order page SHALL show the estimated total, the invoiced total and their difference.

#### Scenario: Order with estimates
- **WHEN** a user saves an order with an estimated goods amount of 12.10 and an estimated shipping amount of 9.08
- **THEN** the order is saved with an estimated total of 21.18

#### Scenario: Order without estimates
- **WHEN** a user saves an order without estimated amounts
- **THEN** the order is saved and the order page shows no estimate or difference

#### Scenario: Shipping invoiced above the estimate
- **WHEN** an order estimated at 12.10 goods and 9.08 shipping receives a goods invoice of 12.10 and a shipping and handling invoice of 10.50
- **THEN** the order page shows an estimated total of 21.18, an invoiced total of 22.60 and a difference of 1.42

#### Scenario: Negative estimate
- **WHEN** a user saves an order with an estimated shipping amount of -5
- **THEN** the order is not saved and a validation error is shown on the estimated shipping amount

### Requirement: Purchase reference setting
Each company SHALL have a "Require purchase reference" setting, on by default and editable from the company form. While it is on, a purchase order SHALL NOT be saved without a reference. A reference SHALL be unique among the non-cancelled purchase orders of the same supplier in the company.

#### Scenario: Missing reference when required
- **WHEN** a company with the setting on saves a purchase order without a reference
- **THEN** the order is not saved and a validation error is shown on the reference

#### Scenario: Missing reference when optional
- **WHEN** a company with the setting off saves a purchase order without a reference
- **THEN** the order is saved

#### Scenario: Duplicate reference for the same supplier
- **WHEN** supplier "Acme" already has an open order with reference "PO-0037" and a user saves another order of "Acme" with that reference
- **THEN** the order is not saved and a validation error is shown on the reference

### Requirement: Supplier invoices of an order
A purchase order SHALL hold zero or more supplier invoices. Each SHALL have the supplier's invoice number, an issue date, an optional due date no earlier than the issue date, the exchange rate of the order currency (prefilled with the current company rate, editable while draft), and an optional PDF or image attachment. The invoice number SHALL be unique among the supplier's non-cancelled invoices in the company.

#### Scenario: One order, two invoices
- **WHEN** a user adds invoice "23088791" with the goods line and invoice "23088924" with the service-fee line to order "PO-0037" of "Acme"
- **THEN** the order page lists both invoices and the order total is the sum of their totals

#### Scenario: Duplicate invoice number for the same supplier
- **WHEN** "Acme" already has a confirmed invoice "23088791" and a user adds another invoice "23088791" of "Acme" to any order
- **THEN** the invoice is not saved and a validation error is shown on the invoice number

#### Scenario: Reusing the number of a cancelled invoice
- **WHEN** the only invoice "123" of "Acme" is cancelled and a user adds a new invoice "123" of "Acme"
- **THEN** the invoice is saved

#### Scenario: Due date before issue date
- **WHEN** a user saves an invoice with issue date 2026-12-10 and due date 2026-12-01
- **THEN** the invoice is not saved and a validation error is shown on the due date

#### Scenario: Downloading the attachment
- **WHEN** a user with `read purchase` opens an invoice with a PDF attachment
- **THEN** the attachment can be downloaded from the invoice page

### Requirement: Supplier invoice lines
A supplier invoice SHALL have at least one line. Each line SHALL be either a product of the company or a free-text line with a description, and SHALL have a quantity greater than zero, a unit cost of zero or more, a discount percentage between 0 and 100 and a tax percentage of zero or more.

#### Scenario: Free-text service line
- **WHEN** a user saves an invoice with a free-text line "Dropship service fees" of 1 unit at 9.08
- **THEN** the invoice is saved with that line and no product

#### Scenario: Line without product or description
- **WHEN** a user saves an invoice line with neither a product nor a description
- **THEN** the invoice is not saved and a validation error is shown on that line

#### Scenario: Product of another company
- **WHEN** a user saves an invoice line with a product of another company
- **THEN** the invoice is not saved and a validation error is shown on that line

### Requirement: Supplier invoice totals
Each line SHALL store its subtotal (quantity × unit cost minus the discount percentage), its tax amount (subtotal × tax percentage) and its total, each rounded to 2 decimals. The invoice subtotal, tax and total SHALL be the sums of the rounded line values. The order total SHALL be the sum of its non-cancelled invoice totals.

#### Scenario: Line with supplier discount
- **WHEN** an invoice has a line of 1 unit at 22.00 with 45% discount and 0% tax
- **THEN** the line subtotal and total are 12.10 and the invoice total is 12.10

#### Scenario: Totals with tax
- **WHEN** an invoice has a line of 10 units at 5.00 with 10% discount and 21% tax
- **THEN** the line subtotal is 45.00, its tax is 9.45 and its total is 54.45

### Requirement: Currency equivalent
When the order currency differs from the company currency, the order page and each invoice page SHALL show their totals in the company currency, converted with each invoice's exchange rate.

#### Scenario: Invoice in a foreign currency
- **WHEN** an invoice of 100 USD with rate 1200 belongs to an order of a company whose currency is ARS
- **THEN** the invoice page shows the equivalent total of 120000 ARS

### Requirement: Supplier invoice lifecycle
A supplier invoice SHALL be draft, confirmed, partially paid, paid or cancelled. Only drafts SHALL be edited or deleted. Confirming SHALL turn a draft into confirmed and MAY be done when saving ("Save and confirm"). A confirmed invoice without payments SHALL be cancellable, keeping its number with status cancelled. An invoice with payments SHALL NOT be cancelled.

#### Scenario: Editing a confirmed invoice
- **WHEN** a user tries to edit the lines of a confirmed invoice
- **THEN** the change is rejected; the web hides the edit action and the API answers 409 conflict

#### Scenario: Cancelling a paid invoice
- **WHEN** a user tries to cancel an invoice that has a payment
- **THEN** the invoice is not cancelled and an error message says its payments must be deleted first

### Requirement: Purchase order status
A purchase order SHALL be open while it has no invoices or any of its non-cancelled invoices is draft or not fully paid, and paid when it has at least one non-cancelled invoice and all of them are paid. An order SHALL be cancellable, or deletable, only while none of its invoices is confirmed, partially paid or paid. Cancelling an order SHALL cancel its draft invoices.

#### Scenario: Order paid
- **WHEN** both invoices of an order become paid
- **THEN** the order is paid

#### Scenario: Cancelling an order with a confirmed invoice
- **WHEN** a user tries to cancel an order that has a confirmed invoice
- **THEN** the order is not cancelled and an error message says its invoices must be cancelled first

#### Scenario: Adding an invoice to a cancelled order
- **WHEN** a user tries to add an invoice to a cancelled order
- **THEN** the invoice is not saved and an error message is shown

### Requirement: Track stock setting
Each company SHALL have a "Track stock" setting, on by default and editable from the company form. Companies that exist when the change is deployed SHALL have it on.

#### Scenario: Turning the setting off
- **WHEN** a company administrator turns "Track stock" off in the company form
- **THEN** later invoice confirmations of that company do not change any product

### Requirement: Confirming adds stock
When the company tracks stock, confirming a supplier invoice SHALL add the quantity of each product line to that product's stock, in the same operation as the confirmation. Free-text lines SHALL NOT change any product. When the company does not track stock, confirming SHALL NOT change any product.

#### Scenario: Stock after confirmation
- **WHEN** a company that tracks stock confirms an invoice with 10 units of product "Book", whose stock is 3
- **THEN** the stock of "Book" is 13

#### Scenario: Company without stock tracking
- **WHEN** a company that does not track stock confirms an invoice with 10 units of product "Book", whose stock is 3
- **THEN** the stock of "Book" stays 3 and its cost does not change

### Requirement: Confirming updates product cost
When the company tracks stock, confirming a supplier invoice SHALL set each product line's product cost to the line unit cost after discount and before tax, converted to the product currency with the invoice rate and the current company rate of the product currency, rounded to 2 decimals. When a product appears in several lines, the last line SHALL win.

#### Scenario: Cost in the same currency
- **WHEN** an invoice in GBP confirms a line of product "Book" (currency GBP) at 22.00 with 45% discount
- **THEN** the cost of "Book" is 12.10

#### Scenario: Cost in another currency
- **WHEN** an invoice in USD with rate 1200 confirms a line of product "Book" (currency ARS) at 2.00
- **THEN** the cost of "Book" is 2400.00

### Requirement: Cancelling reverts stock
Cancelling a supplier invoice whose confirmation added stock SHALL subtract the same quantities from the products, never below zero, even when the company has turned "Track stock" off since then. Cancelling SHALL NOT revert product cost. Cancelling an invoice whose confirmation did not add stock SHALL NOT change any product.

#### Scenario: Cancel after confirmation
- **WHEN** an invoice that added 10 units of "Book" is cancelled and the stock of "Book" is 13
- **THEN** the stock of "Book" is 3

#### Scenario: Invoice confirmed without stock tracking
- **WHEN** an invoice confirmed while the company did not track stock is cancelled after the company turned tracking on
- **THEN** no product stock changes

### Requirement: Purchase management
Users with `read purchase` SHALL list the purchase orders of the active company, filtered by supplier, branch (when the company has several), reference, status, order-date range and overdue invoices. They SHALL open an order to see its invoices, totals and balance, and SHALL open an invoice to see its lines, payments and attachment. The supplier page SHALL list that supplier's orders.

#### Scenario: Finding an order by reference
- **WHEN** a user searches the purchase list for "PO-0037"
- **THEN** the order with that reference is listed with its two invoices' total

#### Scenario: Order of another company
- **WHEN** a user opens a purchase order or supplier invoice of another company
- **THEN** the request returns not found

### Requirement: Purchase permissions
The system SHALL provide the permissions `create purchase`, `read purchase`, `update purchase` (edit and confirm), `delete purchase` (delete drafts and cancel) and `pay purchase`. Company administrators and accountants SHALL have all five. Other roles SHALL have none by default.

#### Scenario: Seller opens purchases
- **WHEN** a seller without purchase permissions opens the purchase list
- **THEN** the request is forbidden and the menu does not show purchases

### Requirement: Purchase API
The API SHALL list, read, create, update, cancel and delete purchase orders, and SHALL create, read, update, confirm, cancel and delete their supplier invoices, applying the same validation, company scoping, permissions and lifecycle rules as the web. An operation not allowed by the current status SHALL answer 409 conflict.

#### Scenario: Creating an invoice through the API
- **WHEN** an API client with `create purchase` posts a valid invoice with lines to an open order
- **THEN** the API answers 201 with the invoice, its lines and totals

#### Scenario: Updating a confirmed invoice through the API
- **WHEN** an API client updates a confirmed invoice
- **THEN** the API answers 409 conflict and the invoice is unchanged
