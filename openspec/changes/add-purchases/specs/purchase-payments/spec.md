# Spec Delta

## Purpose

Lets a company record what it pays its suppliers as expense transactions. One payment can settle several supplier invoices from one or more purchase orders, and the company can see at any time whether each invoice and order is unpaid, partially paid, paid or overdue.

## ADDED Requirements

### Requirement: Supplier payments are expense transactions
A supplier payment SHALL be an expense transaction with status paid. It SHALL reference the supplier and carry a payment method, an amount, a currency and the exchange rate of that currency to the company currency. It SHALL appear in the accounting list like any other transaction and SHALL count in the balance of its account.

#### Scenario: Payment listed in accounting
- **WHEN** a user registers a payment of two invoices of supplier "Acme"
- **THEN** the accounting list shows one expense transaction for "Acme" that names both supplier invoice numbers

### Requirement: One payment settles several invoices
A supplier payment SHALL settle one or more supplier invoices of the same supplier and company, from the same or different purchase orders, each with its own settled amount in the order currency. Every invoice SHALL be confirmed or partially paid. A settled amount SHALL be greater than zero and SHALL NOT exceed the outstanding balance of its invoice.

#### Scenario: Goods and service fee of one order paid together
- **WHEN** order "PO-0037" of "Acme" has invoices of 12.10 and 9.08 and a user registers one payment settling both in full
- **THEN** a single transaction of 21.18 is saved, both invoices are paid and the order is paid

#### Scenario: Invoices of several orders paid together
- **WHEN** "Acme" has open invoices in orders "PO-0037" and "PO-0041" and a user registers one payment settling all of them
- **THEN** a single transaction is saved and every invoice and both orders are paid

#### Scenario: Invoices of different suppliers
- **WHEN** a user registers a payment that settles an invoice of "Acme" and an invoice of "Globex"
- **THEN** the payment is not saved and a validation error is shown

#### Scenario: Amount above the balance
- **WHEN** an invoice of 500 with 300 already paid is settled with 300 in a new payment
- **THEN** the payment is not saved and a validation error says the balance is 200

#### Scenario: Paying a draft or cancelled invoice
- **WHEN** a user registers a payment that settles a draft or cancelled invoice
- **THEN** the payment is not saved and a validation error is shown on that invoice

#### Scenario: Invoice of another company
- **WHEN** a user registers a payment that settles an invoice of another company
- **THEN** the request returns not found and no payment is saved

### Requirement: Payment amount and currency
The invoices of one payment SHALL share one currency. The payment currency SHALL default to that currency and MAY be any currency with a rate in the company, with its rate defaulting to the current company rate and editable. The payment amount SHALL be the sum of the settled amounts converted with each invoice rate and the payment rate, rounded to 2 decimals.

#### Scenario: Paying USD invoices in ARS
- **WHEN** two invoices of 30 USD and 20 USD issued with rate 1200 are fully settled by a payment in ARS
- **THEN** the payment amount is 60000 ARS

#### Scenario: Invoices in different currencies
- **WHEN** a user registers one payment that settles an invoice in USD and an invoice in EUR
- **THEN** the payment is not saved and a validation error is shown

### Requirement: Payment methods and accounts
Supplier payments SHALL use the same payment methods as invoice payments. A transfer or Bizum payment SHALL require a source account of the company. A cash payment without an account SHALL come from the cash account of the branch of the first invoice's order. A payment SHALL accept an optional reference, category and attachment (image or PDF).

#### Scenario: Transfer without account
- **WHEN** a user registers a transfer payment to a supplier without a source account
- **THEN** the payment is not saved and a validation error is shown on the account

#### Scenario: Cash payment
- **WHEN** a user registers a cash payment of an invoice whose order belongs to branch "Centro", without choosing an account
- **THEN** the payment comes from the cash account of branch "Centro"

### Requirement: Registering supplier payments
Users with `pay purchase` SHALL register a payment from a supplier invoice, a purchase order or a supplier page. The form SHALL list every confirmed and partially paid invoice of that supplier, grouped by order reference, and preselect the invoices of the invoice or order it was opened from. Each selected invoice's settled amount SHALL default to its outstanding balance.

#### Scenario: Opening the form from an order
- **WHEN** a user opens "Register payment" on order "PO-0037" of "Acme", which has two open invoices, and "Acme" has open invoices in another order
- **THEN** the form lists all open invoices of "Acme" with the two invoices of "PO-0037" selected at their balance

#### Scenario: User without payment permission
- **WHEN** a user without `pay purchase` opens a purchase order
- **THEN** the page shows no "Register payment" action and posting a payment is forbidden

### Requirement: Supplier invoice payment status
A non-draft, non-cancelled supplier invoice SHALL be confirmed when nothing is settled, partially paid when the settled amount is above zero and below its total, and paid when it equals its total. Invoice status and balance, and the status of its order, SHALL be updated whenever one of its payments is created or deleted, from any screen or the API.

#### Scenario: Partial payment
- **WHEN** an invoice of 500 receives a settled amount of 200
- **THEN** the invoice is partially paid with a balance of 300 and its order stays open

#### Scenario: Deleting a shared payment
- **WHEN** a payment that settled invoices of two orders is deleted from the accounting screen
- **THEN** every one of those invoices and orders goes back to its previous balance and status

### Requirement: Supplier payments keep their amounts
The amount, currency, exchange rate and supplier of a transaction that settles supplier invoices SHALL NOT be edited, from the web or the API. To correct them the payment SHALL be deleted and registered again. Its other fields (date, reference, notes, category, attachment) SHALL stay editable.

#### Scenario: Editing the amount of a supplier payment
- **WHEN** a user edits the amount of a transaction that settles supplier invoices
- **THEN** the change is rejected with a validation error and the invoices keep their balance

#### Scenario: Editing the reference
- **WHEN** a user changes the reference of a supplier payment
- **THEN** the reference is saved and the invoices keep their balance

### Requirement: Overdue invoices
A supplier invoice SHALL be overdue when it has a due date earlier than today and an outstanding balance, and it is not draft or cancelled. The purchase list SHALL mark orders with an overdue invoice and allow filtering by them.

#### Scenario: Overdue invoice
- **WHEN** today is 2026-12-22 and a confirmed invoice due on 2026-12-15 has a balance of 100
- **THEN** the invoice is overdue and its order is marked in the purchase list

#### Scenario: Paid invoice after its due date
- **WHEN** an invoice due on 2026-12-15 is fully paid
- **THEN** it is not overdue

### Requirement: Supplier payment API
The API SHALL register a supplier payment that settles one or more supplier invoices, and SHALL return each invoice's payments, balance and status. It SHALL apply the same validation, company scoping and permissions as the web.

#### Scenario: Registering a payment through the API
- **WHEN** an API client with `pay purchase` posts a payment that settles open invoices of two orders of one supplier
- **THEN** the API answers 201 with the transaction and the settled amount of each invoice
