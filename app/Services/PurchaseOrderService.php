<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Branch;
use App\Models\Company;
use App\Models\Purchase;
use App\Models\Purchase\Invoice as PurchaseInvoice;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Purchase orders: the order placed with a supplier, its reference and estimate, and its status from its invoices.
 */
class PurchaseOrderService
{
    public function __construct(
        private ExchangeRateService $exchangeRateService,
    ) {}

    /**
     * Creates or updates a purchase order. Supplier and currency are fixed once an invoice has been confirmed. An
     * order keeps its supplier and branch when they are deleted; it cannot move to a deleted one.
     *
     * @param  array{branch_id?: int|string|null, supplier_id?: int|string|null, reference?: string|null, order_date?: string|null, currency?: string|null, estimated_goods_amount?: string|float|int|null, estimated_shipping_amount?: string|float|int|null, notes?: string|null}  $data
     *
     * @throws ValidationException when the order breaks a purchase rule
     * @throws ModelNotFoundException when the supplier or branch does not belong to the company
     */
    public function saveOrder(Company $company, array $data, ?Purchase $purchase = null): Purchase
    {
        return DB::transaction(function () use ($company, $data, $purchase): Purchase {
            $purchase = $purchase !== null ? $this->lockOpenOrder($company, $purchase) : null;

            $supplierId = (int) ($data['supplier_id'] ?? $purchase?->supplier_id);
            $supplier = Supplier::query()
                ->where('company_id', $company->id)
                ->when($supplierId === $purchase?->supplier_id, fn ($query) => $query->withTrashed())
                ->lockForUpdate()
                ->findOrFail($supplierId);
            $branchId = (int) ($data['branch_id'] ?? $purchase->branch_id ?? $this->defaultBranchId($company));
            $branch = Branch::query()
                ->ofCompany($company->id)
                ->when($branchId === $purchase?->branch_id, fn ($query) => $query->withTrashed())
                ->findOrFail($branchId);
            $currency = strtoupper((string) (($data['currency'] ?? null) ?: ($purchase->currency ?? $company->currency)));
            $reference = trim((string) ($data['reference'] ?? ''));
            $reference = $reference === '' ? null : $reference;

            $this->exchangeRateService->rate($company, $currency);

            $changesCurrency = $purchase !== null && $currency !== strtoupper($purchase->currency);

            if ($purchase !== null) {
                $this->ensureOrderChangeAllowed($purchase, $supplier, $currency);
            }

            $this->ensureReference($company, $supplier->id, $reference, $purchase);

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
                    ->update(['exchange_rate' => $this->exchangeRateService->resolveRate($company, $currency, null)]);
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
     * An order is paid when it has invoices that are not cancelled and every one of them is paid; open otherwise.
     * A cancelled order keeps its status. The status is read once the current transaction is committed, so the
     * last of two payments saved at the same time sees the invoices both of them paid.
     */
    public function refreshOrderStatus(Purchase $purchase): void
    {
        $purchaseId = $purchase->getKey();

        DB::afterCommit(fn () => $this->recalculateOrderStatus($purchaseId));
    }

    private function recalculateOrderStatus(int $purchaseId): void
    {
        DB::transaction(function () use ($purchaseId): void {
            $purchase = Purchase::query()->whereKey($purchaseId)->lockForUpdate()->first();

            if ($purchase === null || $purchase->isCancelled()) {
                return;
            }

            $statuses = $purchase->invoices()->where('status', '!=', PurchaseInvoice::CANCELLED)->pluck('status');
            $status = $statuses->isNotEmpty() && $statuses->every(fn (string $status): bool => $status === PurchaseInvoice::PAID)
                ? Purchase::PAID
                : Purchase::OPEN;

            if ($purchase->status !== $status) {
                $purchase->update(['status' => $status]);
            }
        });
    }

    /**
     * @throws ValidationException when the order is not open
     */
    private function lockOpenOrder(Company $company, Purchase $purchase): Purchase
    {
        $purchase = Purchase::query()->ofCompany($company->id)->whereKey($purchase->getKey())->lockForUpdate()->firstOrFail();

        if (! $purchase->isOpen()) {
            throw ValidationException::withMessages(['purchase' => __('Only open purchase orders can be edited')]);
        }

        return $purchase;
    }

    /**
     * Supplier and currency are fixed once an invoice is confirmed, and the invoice numbers of the order must stay
     * unique under the supplier it moves to.
     *
     * @throws ValidationException
     */
    private function ensureOrderChangeAllowed(Purchase $purchase, Supplier $supplier, string $currency): void
    {
        $changesSupplier = $supplier->id !== $purchase->supplier_id;
        $changesCurrency = $currency !== strtoupper($purchase->currency);

        if (($changesSupplier || $changesCurrency) && $purchase->hasConfirmedInvoices()) {
            throw ValidationException::withMessages(['supplier_id' => __('The supplier and currency cannot change once an invoice of the order is confirmed')]);
        }

        if ($changesSupplier) {
            $this->ensureInvoiceNumbersFree($purchase, $supplier);
        }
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

    private static function nullableAmount(string|float|int|null $amount): ?string
    {
        return $amount === null || $amount === '' ? null : ExchangeRateService::round((string) $amount);
    }
}
