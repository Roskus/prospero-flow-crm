<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Company;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\Purchase\Invoice as PurchaseInvoice;
use App\Models\Supplier;
use App\Models\Transaction;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Supplier invoices of a purchase order: their lines and totals, confirmation and cancellation, and the paid
 * amount and status their payments give them.
 */
class PurchaseInvoiceService
{
    public const string ATTACHMENT_DISK = 'local';

    public function __construct(
        private ExchangeRateService $exchangeRateService,
        private PurchaseOrderService $purchaseOrderService,
        private PurchaseStockService $purchaseStockService,
    ) {}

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

            $invoice = $invoice !== null ? $this->lockDraftInvoice($purchase, $invoice) : null;

            Supplier::withTrashed()->whereKey($purchase->supplier_id)->lockForUpdate()->first();
            $company = Company::withTrashed()->findOrFail($purchase->company_id);
            $number = trim((string) ($data['supplier_invoice_number'] ?? $invoice?->supplier_invoice_number));
            [$issueDate, $dueDate] = $this->invoiceDates($data, $invoice);

            if ($number === '') {
                throw ValidationException::withMessages(['supplier_invoice_number' => __('The supplier invoice number is required')]);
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
                'exchange_rate' => $this->exchangeRateService->resolveRate($company, $purchase->currency, $data['exchange_rate'] ?? null),
                'subtotal' => $lines->reduce(fn (string $sum, array $line): string => bcadd($sum, $line['subtotal'], 2), '0'),
                'tax' => $lines->reduce(fn (string $sum, array $line): string => bcadd($sum, $line['tax_amount'], 2), '0'),
                'total' => $total,
            ]);

            if (($data['attachment'] ?? null) instanceof UploadedFile) {
                $this->storeAttachment($invoice, $data['attachment'], $purchase->company_id);
            }

            $invoice->save();
            $invoice->items()->delete();
            $invoice->items()->createMany($lines->all());
            $this->purchaseOrderService->refreshOrderStatus($purchase);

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
                $this->purchaseStockService->add($company, $purchase, $invoice);
            }

            $invoice->update([
                'status' => PurchaseInvoice::CONFIRMED,
                'confirmed_at' => now(),
                'stock_applied' => $stockApplied,
            ]);

            $this->purchaseOrderService->refreshOrderStatus($purchase);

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
                $this->purchaseStockService->remove($invoice);
            }

            $invoice->update(['status' => PurchaseInvoice::CANCELLED, 'cancelled_at' => now()]);
            $this->purchaseOrderService->refreshOrderStatus(Purchase::query()->findOrFail($invoice->purchase_id));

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
            $this->purchaseOrderService->refreshOrderStatus(Purchase::query()->findOrFail($invoice->purchase_id));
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

            $this->purchaseOrderService->refreshOrderStatus(Purchase::query()->findOrFail($locked->purchase_id));
        });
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

            $description = trim((string) ($item['description'] ?? ''));
            if ($description === '') {
                $description = (string) ($product->name ?? '');
            }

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
     * @throws ValidationException when the invoice is not a draft
     */
    private function lockDraftInvoice(Purchase $purchase, PurchaseInvoice $invoice): PurchaseInvoice
    {
        $invoice = PurchaseInvoice::query()->where('purchase_id', $purchase->id)->whereKey($invoice->getKey())->lockForUpdate()->firstOrFail();

        if (! $invoice->isDraft()) {
            throw ValidationException::withMessages(['invoice' => __('Only draft invoices can be edited')]);
        }

        return $invoice;
    }

    /**
     * Issue and due date of the invoice: the given ones, or those it already has. Leaving the due date empty clears it.
     *
     * @param  array<string, mixed>  $data
     * @return array{string, ?string}
     *
     * @throws ValidationException when the due date is earlier than the issue date
     */
    private function invoiceDates(array $data, ?PurchaseInvoice $invoice): array
    {
        $issueDate = (string) ($data['issue_date'] ?? $invoice?->issue_date?->toDateString() ?? today()->toDateString());
        $dueDate = $invoice?->due_date?->toDateString();
        if (array_key_exists('due_date', $data)) {
            $dueDate = $data['due_date'] ?: null;
        }

        if ($dueDate !== null && $dueDate < $issueDate) {
            throw ValidationException::withMessages(['due_date' => __('The due date cannot be earlier than the issue date.')]);
        }

        return [$issueDate, $dueDate];
    }

    /**
     * Stores the invoice file on the private disk; the replaced file is deleted once the change is committed.
     *
     * @throws ValidationException when the file cannot be written, so the invoice keeps its current file
     */
    private function storeAttachment(PurchaseInvoice $invoice, UploadedFile $file, int $companyId): void
    {
        $path = $file->store('purchases/'.$companyId, self::ATTACHMENT_DISK);

        if ($path === false) {
            throw ValidationException::withMessages(['attachment' => __('The file could not be stored, try again')]);
        }

        $previous = $invoice->attachment;
        $invoice->attachment = $path;

        if ($previous !== null) {
            DB::afterCommit(fn () => Storage::disk(self::ATTACHMENT_DISK)->delete($previous));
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
     * Amounts of purchase invoices are stored as decimal(18,2): 16 integer digits.
     */
    private static function fitsAmountColumn(string $amount): bool
    {
        return bccomp($amount, '9999999999999999.99', 2) <= 0;
    }
}
