<?php

declare(strict_types=1);

namespace App\Services;

use App\Helpers\CurrencyHelper;
use App\Models\Bank\Account;
use App\Models\Branch;
use App\Models\Company;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\Purchase\Invoice as PurchaseInvoice;
use App\Models\Purchase\InvoiceItem;
use App\Models\Supplier;
use App\Models\Transaction;
use App\Models\Transaction\Category;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Purchase orders, the supplier invoices loaded into them, their effect on product stock and the payments to suppliers.
 */
class PurchaseService
{
    public const string ATTACHMENT_DISK = 'local';

    public function __construct(
        private ExchangeRateService $exchangeRateService,
        private CashAccountService $cashAccountService,
    ) {}

    /**
     * Creates or updates a purchase order. Supplier and currency are fixed once an invoice has been confirmed.
     *
     * @param  array{branch_id?: int|string|null, supplier_id?: int|string|null, reference?: string|null, order_date?: string|null, currency?: string|null, estimated_goods_amount?: string|float|int|null, estimated_shipping_amount?: string|float|int|null, notes?: string|null}  $data
     *
     * @throws ValidationException when the order breaks a purchase rule
     * @throws ModelNotFoundException when the supplier or branch does not belong to the company
     */
    public function saveOrder(Company $company, array $data, ?Purchase $purchase = null): Purchase
    {
        return DB::transaction(function () use ($company, $data, $purchase): Purchase {
            if ($purchase !== null) {
                $purchase = Purchase::query()->ofCompany($company->id)->whereKey($purchase->getKey())->lockForUpdate()->firstOrFail();

                if (! $purchase->isOpen()) {
                    throw ValidationException::withMessages(['purchase' => __('Only open purchase orders can be edited')]);
                }
            }

            $supplierId = (int) ($data['supplier_id'] ?? $purchase?->supplier_id);
            $supplier = Supplier::query()->where('company_id', $company->id)->lockForUpdate()->findOrFail($supplierId);
            $branchId = (int) ($data['branch_id'] ?? $purchase->branch_id ?? $this->defaultBranchId($company));
            $branch = Branch::query()->ofCompany($company->id)->findOrFail($branchId);
            $currency = strtoupper((string) (($data['currency'] ?? null) ?: ($purchase->currency ?? $company->currency)));
            $reference = trim((string) ($data['reference'] ?? '')) ?: null;

            $this->exchangeRateService->rate($company, $currency);

            if ($purchase !== null && $purchase->hasConfirmedInvoices()
                && ($supplier->id !== $purchase->supplier_id || $currency !== strtoupper($purchase->currency))) {
                throw ValidationException::withMessages(['supplier_id' => __('The supplier and currency cannot change once an invoice of the order is confirmed')]);
            }

            $this->ensureReference($company, $supplier->id, $reference, $purchase);

            $changesSupplier = $purchase !== null && $supplier->id !== $purchase->supplier_id;
            $changesCurrency = $purchase !== null && $currency !== strtoupper($purchase->currency);

            if ($changesSupplier) {
                $this->ensureInvoiceNumbersFree($purchase, $supplier);
            }

            $purchase ??= new Purchase([
                'company_id' => $company->id,
                'status' => Purchase::OPEN,
                'created_by' => Auth::id(),
            ]);

            $purchase->fill([
                'branch_id' => $branch->id,
                'supplier_id' => $supplier->id,
                'reference' => $reference,
                'order_date' => $data['order_date'] ?? ($purchase->exists ? $purchase->order_date->toDateString() : today()->toDateString()),
                'currency' => $currency,
                'estimated_goods_amount' => self::nullableAmount($data['estimated_goods_amount'] ?? null),
                'estimated_shipping_amount' => self::nullableAmount($data['estimated_shipping_amount'] ?? null),
                'notes' => $data['notes'] ?? null,
            ]);
            $purchase->save();

            if ($changesCurrency) {
                $purchase->invoices()->where('status', PurchaseInvoice::DRAFT)
                    ->update(['exchange_rate' => $this->exchangeRate($company, $currency, null)]);
            }

            return $purchase;
        });
    }

    /**
     * Cancels an order whose invoices are all drafts or cancelled; its drafts are cancelled with it.
     *
     * @throws ValidationException when an invoice of the order has been confirmed
     */
    public function cancelOrder(Purchase $purchase): Purchase
    {
        return DB::transaction(function () use ($purchase): Purchase {
            $purchase = Purchase::query()->whereKey($purchase->getKey())->lockForUpdate()->firstOrFail();

            if ($purchase->isCancelled()) {
                throw ValidationException::withMessages(['purchase' => __('The purchase order is already cancelled')]);
            }

            $this->ensureWithoutConfirmedInvoices($purchase);

            $purchase->invoices()->where('status', PurchaseInvoice::DRAFT)->update(['status' => PurchaseInvoice::CANCELLED, 'cancelled_at' => now()]);
            $purchase->update(['status' => Purchase::CANCELLED]);

            return $purchase;
        });
    }

    /**
     * Deletes an order whose invoices are all drafts or cancelled, with its draft invoices.
     *
     * @throws ValidationException when an invoice of the order has been confirmed
     */
    public function deleteOrder(Purchase $purchase): void
    {
        DB::transaction(function () use ($purchase): void {
            $purchase = Purchase::query()->whereKey($purchase->getKey())->lockForUpdate()->firstOrFail();
            $this->ensureWithoutConfirmedInvoices($purchase);

            $purchase->invoices()->get()->each(fn (PurchaseInvoice $invoice) => $invoice->delete());
            $purchase->delete();
        });
    }

    /**
     * Creates or updates a draft supplier invoice of an open order with its lines and totals.
     *
     * @param  array{supplier_invoice_number?: string|null, issue_date?: string|null, due_date?: string|null, exchange_rate?: string|float|int|null, items?: list<array{product_id?: int|string|null, description?: string|null, quantity: string|float|int, unit_cost: string|float|int, discount?: string|float|int|null, tax?: string|float|int|null}>, attachment?: UploadedFile|null}  $data
     *
     * @throws ValidationException when the invoice breaks a purchase rule
     */
    public function saveInvoice(Purchase $purchase, array $data, ?PurchaseInvoice $invoice = null): PurchaseInvoice
    {
        return DB::transaction(function () use ($purchase, $data, $invoice): PurchaseInvoice {
            $purchase = Purchase::query()->whereKey($purchase->getKey())->lockForUpdate()->firstOrFail();

            if ($purchase->isCancelled()) {
                throw ValidationException::withMessages(['purchase' => __('A cancelled purchase order cannot receive invoices')]);
            }

            if ($invoice !== null) {
                $invoice = PurchaseInvoice::query()->where('purchase_id', $purchase->id)->whereKey($invoice->getKey())->lockForUpdate()->firstOrFail();

                if (! $invoice->isDraft()) {
                    throw ValidationException::withMessages(['invoice' => __('Only draft invoices can be edited')]);
                }
            }

            Supplier::withTrashed()->whereKey($purchase->supplier_id)->lockForUpdate()->first();
            $company = Company::withTrashed()->findOrFail($purchase->company_id);
            $number = trim((string) ($data['supplier_invoice_number'] ?? $invoice?->supplier_invoice_number));
            $issueDate = (string) ($data['issue_date'] ?? $invoice?->issue_date?->toDateString() ?? today()->toDateString());
            $dueDate = $invoice?->due_date?->toDateString();
            if (array_key_exists('due_date', $data)) {
                $dueDate = $data['due_date'] ?: null;
            }

            if ($number === '') {
                throw ValidationException::withMessages(['supplier_invoice_number' => __('The supplier invoice number is required')]);
            }

            if ($dueDate !== null && $dueDate < $issueDate) {
                throw ValidationException::withMessages(['due_date' => __('The due date cannot be earlier than the issue date.')]);
            }

            $this->ensureInvoiceNumber($purchase, $number, $invoice);
            $lines = $this->prepareLines($company, $data['items'] ?? []);

            $invoice ??= new PurchaseInvoice([
                'purchase_id' => $purchase->id,
                'status' => PurchaseInvoice::DRAFT,
                'created_by' => Auth::id(),
            ]);

            $total = $lines->reduce(fn (string $sum, array $line): string => bcadd($sum, $line['total'], 2), '0');
            if (! self::fitsAmountColumn($total)) {
                throw ValidationException::withMessages(['items' => __('The invoice total is too large')]);
            }

            $invoice->fill([
                'supplier_invoice_number' => $number,
                'issue_date' => $issueDate,
                'due_date' => $dueDate,
                'exchange_rate' => $this->exchangeRate($company, $purchase->currency, $data['exchange_rate'] ?? null),
                'subtotal' => $lines->reduce(fn (string $sum, array $line): string => bcadd($sum, $line['subtotal'], 2), '0'),
                'tax' => $lines->reduce(fn (string $sum, array $line): string => bcadd($sum, $line['tax_amount'], 2), '0'),
                'total' => $total,
            ]);

            if (($data['attachment'] ?? null) instanceof UploadedFile) {
                $previous = $invoice->attachment;
                $invoice->attachment = $data['attachment']->store('purchases/'.$purchase->company_id, self::ATTACHMENT_DISK);

                if ($previous !== null) {
                    DB::afterCommit(fn () => Storage::disk(self::ATTACHMENT_DISK)->delete($previous));
                }
            }

            $invoice->save();
            $invoice->items()->delete();
            $invoice->items()->createMany($lines->all());
            $this->refreshOrderStatus($purchase);

            return $invoice->load('items');
        });
    }

    /**
     * Confirms a draft invoice. When the company tracks stock, the product lines add their quantity to the stock and
     * set the product cost to the net unit cost of the line; the last line of a product wins.
     *
     * @throws ValidationException when the invoice is not a draft
     */
    public function confirmInvoice(PurchaseInvoice $invoice): PurchaseInvoice
    {
        return DB::transaction(function () use ($invoice): PurchaseInvoice {
            $purchase = Purchase::query()->whereKey($invoice->purchase_id)->lockForUpdate()->firstOrFail();
            $invoice = PurchaseInvoice::query()->whereKey($invoice->getKey())->lockForUpdate()->firstOrFail();

            if (! $invoice->isDraft()) {
                throw ValidationException::withMessages(['invoice' => __('Only draft invoices can be confirmed')]);
            }

            if (! $invoice->items()->exists()) {
                throw ValidationException::withMessages(['invoice' => __('The invoice has no lines')]);
            }

            if ($purchase->isCancelled()) {
                throw ValidationException::withMessages(['invoice' => __('A cancelled purchase order cannot receive invoices')]);
            }

            $company = Company::withTrashed()->findOrFail($purchase->company_id);
            $stockApplied = (bool) $company->track_stock;

            if ($stockApplied) {
                $this->addStock($company, $purchase, $invoice);
            }

            $invoice->update([
                'status' => PurchaseInvoice::CONFIRMED,
                'confirmed_at' => now(),
                'stock_applied' => $stockApplied,
            ]);

            $this->refreshOrderStatus($purchase);

            return $invoice;
        });
    }

    /**
     * Cancels a confirmed or draft invoice without payments. The stock its confirmation added is taken back out,
     * never below zero; the product cost is kept.
     *
     * @throws ValidationException when the invoice has payments or is already cancelled
     */
    public function cancelInvoice(PurchaseInvoice $invoice): PurchaseInvoice
    {
        return DB::transaction(function () use ($invoice): PurchaseInvoice {
            $invoice = PurchaseInvoice::query()->whereKey($invoice->getKey())->lockForUpdate()->firstOrFail();

            if ($invoice->isCancelled()) {
                throw ValidationException::withMessages(['invoice' => __('The invoice is already cancelled')]);
            }

            if ($invoice->hasPayments()) {
                throw ValidationException::withMessages(['invoice' => __('Delete the payments of the invoice before cancelling it')]);
            }

            if ($invoice->stock_applied) {
                $this->removeStock($invoice);
            }

            $invoice->update(['status' => PurchaseInvoice::CANCELLED, 'cancelled_at' => now()]);
            $this->refreshOrderStatus(Purchase::query()->findOrFail($invoice->purchase_id));

            return $invoice;
        });
    }

    /**
     * Deletes a draft invoice with its lines.
     *
     * @throws ValidationException when the invoice is not a draft
     */
    public function deleteInvoice(PurchaseInvoice $invoice): void
    {
        DB::transaction(function () use ($invoice): void {
            $invoice = PurchaseInvoice::query()->whereKey($invoice->getKey())->lockForUpdate()->firstOrFail();

            if (! $invoice->isDraft()) {
                throw ValidationException::withMessages(['invoice' => __('Only draft invoices can be deleted')]);
            }

            $invoice->delete();
            $this->refreshOrderStatus(Purchase::query()->findOrFail($invoice->purchase_id));
        });
    }

    /**
     * Registers one paid expense transaction that settles several open invoices of the supplier, from one or more
     * orders. The payment amount is the sum of the settled amounts converted to the payment currency.
     *
     * @param  array{invoices: array<int|string, array{id: int|string, amount: string|float|int}>, payment_method: string, bank_account_id?: int|string|null, currency?: string|null, exchange_rate?: string|float|int|null, payment_date?: string|null, reference?: string|null, transaction_category_id?: int|string|null, attachment?: UploadedFile|null}  $data
     *
     * @throws ValidationException when the payment breaks a payment rule
     * @throws ModelNotFoundException when an invoice or account does not belong to the supplier company
     */
    public function registerPayment(Supplier $supplier, array $data): Transaction
    {
        return DB::transaction(function () use ($supplier, $data): Transaction {
            $settlements = collect($data['invoices'])
                ->map(fn (array $row): array => ['id' => (int) $row['id'], 'amount' => ExchangeRateService::round((string) $row['amount'])])
                ->filter(fn (array $row): bool => bccomp($row['amount'], '0', 2) !== 0);

            if ($settlements->isEmpty()) {
                throw ValidationException::withMessages(['invoices' => __('Choose at least one invoice to pay')]);
            }

            $invoices = PurchaseInvoice::query()
                ->ofCompany($supplier->company_id)
                ->with('purchase')
                ->whereIn('id', $settlements->pluck('id'))
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            if ($invoices->count() !== $settlements->pluck('id')->unique()->count()) {
                throw (new ModelNotFoundException)->setModel(PurchaseInvoice::class);
            }

            $orderCurrencies = $invoices->map(fn (PurchaseInvoice $invoice): string => strtoupper($invoice->purchase->currency))->unique();
            if ($orderCurrencies->count() > 1) {
                throw ValidationException::withMessages(['invoices' => __('The invoices of one payment must share one currency')]);
            }

            foreach ($settlements as $index => $settlement) {
                /** @var PurchaseInvoice $invoice */
                $invoice = $invoices[$settlement['id']];
                $field = 'invoices.'.$index.'.amount';

                if ($invoice->purchase->supplier_id !== $supplier->id) {
                    throw ValidationException::withMessages(['invoices' => __('Every invoice of the payment must belong to the same supplier')]);
                }

                if (! $invoice->isOpen()) {
                    throw ValidationException::withMessages(['invoice' => __('Invoice :number cannot receive payments', ['number' => $invoice->supplier_invoice_number])]);
                }

                if (bccomp($settlement['amount'], '0', 2) < 0) {
                    throw ValidationException::withMessages([$field => __('The payment amount must be greater than zero')]);
                }

                if (bccomp($settlement['amount'], $invoice->balance(), 2) > 0) {
                    throw ValidationException::withMessages([$field => __('The payment exceeds the balance of invoice :number, which is :balance', [
                        'number' => $invoice->supplier_invoice_number,
                        'balance' => CurrencyHelper::formatIn($invoice->balance(), $invoice->purchase->currency),
                    ])]);
                }
            }

            $method = (string) $data['payment_method'];
            if (! array_key_exists($method, Transaction::PAYMENT_METHODS)) {
                throw ValidationException::withMessages(['payment_method' => __('The payment method is not valid')]);
            }

            $company = Company::withTrashed()->findOrFail($supplier->company_id);
            $orderCurrency = (string) $orderCurrencies->first();
            $currency = strtoupper((string) (($data['currency'] ?? null) ?: $orderCurrency));
            $exchangeRate = $this->exchangeRate($company, $currency, $data['exchange_rate'] ?? null);
            $amount = $this->paymentAmount($settlements, $invoices, $currency, $orderCurrency, $exchangeRate);
            $firstInvoice = $invoices[$settlements->first()['id']];
            $account = $this->paymentAccount($company, $firstInvoice->purchase, $method, $data['bank_account_id'] ?? null);
            $paymentDate = ($data['payment_date'] ?? null) ?: today()->toDateString();
            $numbers = $settlements->map(fn (array $row): string => $invoices[$row['id']]->supplier_invoice_number)->implode(', ');

            $transaction = new Transaction([
                'company_id' => $company->id,
                'issue_date' => $paymentDate,
                'payment_date' => $paymentDate,
                'name' => mb_substr(__('Payment of supplier invoices :numbers', ['numbers' => $numbers]), 0, 80),
                'type' => Transaction::EXPENSE,
                'status' => Transaction::PAID,
                'transaction_category_id' => $this->paymentCategory($company, $data['transaction_category_id'] ?? null),
                'bank_account_id' => $account?->id,
                'supplier_id' => $supplier->id,
                'amount' => $amount,
                'currency' => $currency,
                'exchange_rate' => $exchangeRate,
                'payment_method' => $method,
                'reference' => $data['reference'] ?? null,
            ]);

            if (($data['attachment'] ?? null) instanceof UploadedFile) {
                $transaction->attachment = $data['attachment']->store('accounting/'.$company->id, 'public');
            }

            $transaction->save();

            foreach ($settlements as $settlement) {
                $transaction->purchaseInvoices()->attach($settlement['id'], ['amount' => $settlement['amount']]);
            }

            $invoices->each(fn (PurchaseInvoice $invoice) => $this->refreshPaymentStatus($invoice));

            return $transaction->load('purchaseInvoices');
        });
    }

    /**
     * Paid amount and status of the invoice from the paid, not deleted transactions that settle it, then the
     * status of its order. A draft or cancelled invoice keeps its status.
     */
    public function refreshPaymentStatus(PurchaseInvoice $invoice): void
    {
        DB::transaction(function () use ($invoice): void {
            $locked = PurchaseInvoice::query()->whereKey($invoice->getKey())->lockForUpdate()->firstOrFail();
            $paid = ExchangeRateService::round((string) $locked->payments()
                ->where('transaction.status', Transaction::PAID)
                ->sum('purchase_payment.amount'));

            $locked->paid_amount = $paid;

            if ($locked->isOpen() || $locked->status === PurchaseInvoice::PAID) {
                $locked->status = match (true) {
                    bccomp($paid, '0', 2) <= 0 => PurchaseInvoice::CONFIRMED,
                    bccomp($paid, (string) $locked->total, 2) >= 0 => PurchaseInvoice::PAID,
                    default => PurchaseInvoice::PARTIALLY_PAID,
                };
            }

            $locked->save();
            $invoice->setRawAttributes($locked->getAttributes(), true);

            $this->refreshOrderStatus(Purchase::query()->findOrFail($locked->purchase_id));
        });
    }

    /**
     * An order is paid when it has invoices that are not cancelled and every one of them is paid; open otherwise.
     * A cancelled order keeps its status.
     */
    public function refreshOrderStatus(Purchase $purchase): void
    {
        if ($purchase->isCancelled()) {
            return;
        }

        $statuses = $purchase->invoices()->where('status', '!=', PurchaseInvoice::CANCELLED)->pluck('status');
        $status = $statuses->isNotEmpty() && $statuses->every(fn (string $status): bool => $status === PurchaseInvoice::PAID)
            ? Purchase::PAID
            : Purchase::OPEN;

        if ($purchase->status !== $status) {
            $purchase->update(['status' => $status]);
        }
    }

    /**
     * Each line amount is rounded to 2 decimals: subtotal = quantity × unit cost minus the discount,
     * tax = subtotal × tax%, total = subtotal + tax.
     *
     * @return array{subtotal: string, tax_amount: string, total: string}
     */
    public static function lineTotals(string $quantity, string $unitCost, string $discount, string $taxPercentage): array
    {
        $gross = bcmul($quantity, $unitCost, 10);
        $subtotal = ExchangeRateService::round(bcsub($gross, bcdiv(bcmul($gross, $discount, 10), '100', 10), 10));
        $taxAmount = ExchangeRateService::round(bcdiv(bcmul($subtotal, $taxPercentage, 10), '100', 10));

        return [
            'subtotal' => $subtotal,
            'tax_amount' => $taxAmount,
            'total' => bcadd($subtotal, $taxAmount, 2),
        ];
    }

    /**
     * @param  list<array{product_id?: int|string|null, description?: string|null, quantity: string|float|int, unit_cost: string|float|int, discount?: string|float|int|null, tax?: string|float|int|null}>  $items
     * @return Collection<int, array{product_id: ?int, description: string, quantity: string, unit_cost: string, discount: string, tax: string, subtotal: string, tax_amount: string, total: string}>
     *
     * @throws ValidationException
     */
    private function prepareLines(Company $company, array $items): Collection
    {
        if ($items === []) {
            throw ValidationException::withMessages(['items' => __('The invoice needs at least one line')]);
        }

        $productIds = collect($items)->pluck('product_id')->filter()->map(fn ($id): int => (int) $id)->unique();
        $products = Product::query()->where('company_id', $company->id)->whereIn('id', $productIds)->get()->keyBy('id');

        return collect($items)->values()->map(function (array $item, int $index) use ($products): array {
            $productId = ! empty($item['product_id']) ? (int) $item['product_id'] : null;
            $product = $productId !== null ? $products->get($productId) : null;

            if ($productId !== null && $product === null) {
                throw ValidationException::withMessages(['items.'.$index.'.product_id' => __('The product does not belong to the company')]);
            }

            $description = trim((string) ($item['description'] ?? '')) ?: (string) ($product->name ?? '');
            if ($description === '') {
                throw ValidationException::withMessages(['items.'.$index.'.description' => __('Choose a product or write a description')]);
            }

            $quantity = bcadd((string) $item['quantity'], '0', 3);
            $unitCost = bcadd((string) $item['unit_cost'], '0', 5);
            $discount = bcadd((string) ($item['discount'] ?? 0), '0', 2);
            $tax = bcadd((string) ($item['tax'] ?? 0), '0', 2);

            return [
                'product_id' => $productId,
                'description' => mb_substr($description, 0, 255),
                'quantity' => $quantity,
                'unit_cost' => $unitCost,
                'discount' => $discount,
                'tax' => $tax,
                ...self::lineTotals($quantity, $unitCost, $discount, $tax),
            ];
        });
    }

    /**
     * Adds the quantity of each product line to its product stock and sets the product cost from the last line of
     * each product. A product currency without rate keeps its cost.
     */
    private function addStock(Company $company, Purchase $purchase, PurchaseInvoice $invoice): void
    {
        $lines = $invoice->items()->whereNotNull('product_id')->orderBy('id')->get()->groupBy('product_id');

        foreach ($lines as $productId => $productLines) {
            $product = Product::withTrashed()->where('company_id', $company->id)->whereKey($productId)->lockForUpdate()->first();

            if ($product === null) {
                continue;
            }

            $quantity = $productLines->reduce(fn (string $sum, InvoiceItem $line): string => bcadd($sum, (string) $line->quantity, 3), '0');
            $product->quantity = (int) $product->quantity + (int) floor((float) $quantity);

            $cost = $this->productCost($company, $purchase, $invoice, $product, $productLines->last());
            if ($cost !== null) {
                $product->cost = (float) $cost;
            }

            $product->save();
        }
    }

    /**
     * Takes out of the stock the quantities a confirmation added. Stock is unsigned, so it stops at zero.
     */
    private function removeStock(PurchaseInvoice $invoice): void
    {
        $lines = $invoice->items()->whereNotNull('product_id')->get()->groupBy('product_id');

        foreach ($lines as $productId => $productLines) {
            $product = Product::withTrashed()->whereKey($productId)->lockForUpdate()->first();

            if ($product === null) {
                continue;
            }

            $quantity = (int) floor((float) $productLines->reduce(fn (string $sum, InvoiceItem $line): string => bcadd($sum, (string) $line->quantity, 3), '0'));
            $product->quantity = max(0, (int) $product->quantity - $quantity);
            $product->save();
        }
    }

    /**
     * Net unit cost of the line in the product currency, rounded to 2 decimals, or null when the company has no rate
     * for the product currency.
     */
    private function productCost(Company $company, Purchase $purchase, PurchaseInvoice $invoice, Product $product, InvoiceItem $line): ?string
    {
        $net = $line->netUnitCost();
        $productCurrency = strtoupper((string) ($product->currency ?: $company->currency));

        if ($productCurrency === strtoupper($purchase->currency)) {
            return ExchangeRateService::round($net);
        }

        try {
            $productRate = $this->exchangeRateService->rate($company, $productCurrency);
        } catch (ValidationException) {
            return null;
        }

        return ExchangeRateService::round(bcdiv(bcmul($net, (string) $invoice->exchange_rate, 10), $productRate, 10));
    }

    /**
     * @param  Collection<int|string, array{id: int, amount: string}>  $settlements
     * @param  Collection<int, PurchaseInvoice>  $invoices
     */
    private function paymentAmount(Collection $settlements, Collection $invoices, string $currency, string $orderCurrency, string $exchangeRate): string
    {
        if ($currency === $orderCurrency) {
            return $settlements->reduce(fn (string $sum, array $row): string => bcadd($sum, $row['amount'], 2), '0');
        }

        $inCompanyCurrency = $settlements->reduce(
            fn (string $sum, array $row): string => bcadd($sum, bcmul($row['amount'], (string) $invoices[$row['id']]->exchange_rate, 10), 10),
            '0',
        );

        return ExchangeRateService::round(bcdiv($inCompanyCurrency, $exchangeRate, 10));
    }

    /**
     * Transfers and Bizum come from a chosen account; cash comes from the cash account of the order branch.
     *
     * @throws ValidationException
     * @throws ModelNotFoundException
     */
    private function paymentAccount(Company $company, Purchase $purchase, string $method, int|string|null $accountId): ?Account
    {
        if (! empty($accountId)) {
            return Account::query()->where('company_id', $company->id)->findOrFail((int) $accountId);
        }

        if (in_array($method, Transaction::METHODS_REQUIRING_ACCOUNT, true)) {
            throw ValidationException::withMessages(['bank_account_id' => __('Choose the account the payment comes from')]);
        }

        if ($method === Transaction::METHOD_CASH) {
            return $this->cashAccountService->createForBranch(Branch::withTrashed()->findOrFail($purchase->branch_id));
        }

        return null;
    }

    /**
     * The chosen category of the company, or the purchases category, created when the company has none.
     *
     * @throws ModelNotFoundException
     */
    private function paymentCategory(Company $company, int|string|null $categoryId): int
    {
        if (! empty($categoryId)) {
            return Category::query()->where('company_id', $company->id)->findOrFail((int) $categoryId)->id;
        }

        return Category::firstOrCreate(['company_id' => $company->id, 'name' => Category::PURCHASES])->id;
    }

    /**
     * @throws ValidationException
     */
    private function ensureReference(Company $company, int $supplierId, ?string $reference, ?Purchase $purchase): void
    {
        if ($reference === null) {
            if ($company->require_purchase_reference) {
                throw ValidationException::withMessages(['reference' => __('The reference of the purchase order is required')]);
            }

            return;
        }

        $duplicate = Purchase::query()
            ->ofCompany($company->id)
            ->where('supplier_id', $supplierId)
            ->where('reference', $reference)
            ->where('status', '!=', Purchase::CANCELLED)
            ->when($purchase?->exists, fn ($query) => $query->whereKeyNot($purchase->id))
            ->exists();

        if ($duplicate) {
            throw ValidationException::withMessages(['reference' => __('The supplier already has a purchase order with the reference :reference', ['reference' => $reference])]);
        }
    }

    /**
     * @throws ValidationException
     */
    private function ensureInvoiceNumber(Purchase $purchase, string $number, ?PurchaseInvoice $invoice): void
    {
        $duplicate = PurchaseInvoice::query()
            ->where('supplier_invoice_number', $number)
            ->where('status', '!=', PurchaseInvoice::CANCELLED)
            ->whereHas('purchase', fn ($query) => $query
                ->where('company_id', $purchase->company_id)
                ->where('supplier_id', $purchase->supplier_id))
            ->when($invoice?->exists, fn ($query) => $query->whereKeyNot($invoice->id))
            ->exists();

        if ($duplicate) {
            throw ValidationException::withMessages(['supplier_invoice_number' => __('The supplier already has an invoice with the number :number', ['number' => $number])]);
        }
    }

    /**
     * The active invoice numbers of the order must stay unique under the supplier it moves to.
     *
     * @throws ValidationException
     */
    private function ensureInvoiceNumbersFree(Purchase $purchase, Supplier $supplier): void
    {
        $numbers = $purchase->invoices()->where('status', '!=', PurchaseInvoice::CANCELLED)->pluck('supplier_invoice_number');

        if ($numbers->isEmpty()) {
            return;
        }

        $taken = PurchaseInvoice::query()
            ->whereIn('supplier_invoice_number', $numbers)
            ->where('status', '!=', PurchaseInvoice::CANCELLED)
            ->where('purchase_id', '!=', $purchase->id)
            ->whereHas('purchase', fn ($query) => $query
                ->where('company_id', $purchase->company_id)
                ->where('supplier_id', $supplier->id))
            ->value('supplier_invoice_number');

        if ($taken !== null) {
            throw ValidationException::withMessages(['supplier_id' => __('The supplier already has an invoice with the number :number', ['number' => $taken])]);
        }
    }

    /**
     * Amounts of purchase invoices are stored as decimal(18,2): 16 integer digits.
     */
    private static function fitsAmountColumn(string $amount): bool
    {
        return bccomp($amount, '9999999999999999.99', 2) <= 0;
    }

    /**
     * @throws ValidationException
     */
    private function ensureWithoutConfirmedInvoices(Purchase $purchase): void
    {
        if ($purchase->hasConfirmedInvoices()) {
            throw ValidationException::withMessages(['purchase' => __('Cancel the confirmed invoices of the purchase order first')]);
        }
    }

    /**
     * Branch of a new order when none is chosen: the current branch of the user, or the main branch of the company.
     */
    private function defaultBranchId(Company $company): ?int
    {
        $user = Auth::user();
        $branch = $user instanceof User ? $user->currentBranch() : null;

        return $branch->id ?? $company->mainBranch()->value('id');
    }

    private function exchangeRate(Company $company, string $currency, string|float|int|null $rate): string
    {
        if (strtoupper($currency) === strtoupper((string) $company->currency)) {
            return '1.000000';
        }

        if ($rate !== null && $rate !== '') {
            $normalized = bcadd((string) $rate, '0', 6);

            if (bccomp($normalized, '0', 6) <= 0) {
                throw ValidationException::withMessages(['exchange_rate' => __('The exchange rate must be greater than zero')]);
            }

            return $normalized;
        }

        return $this->exchangeRateService->rate($company, $currency, 'exchange_rate');
    }

    private static function nullableAmount(string|float|int|null $amount): ?string
    {
        return $amount === null || $amount === '' ? null : ExchangeRateService::round((string) $amount);
    }
}
