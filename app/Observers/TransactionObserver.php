<?php

declare(strict_types=1);

namespace App\Observers;

use App\Models\Bank\Account;
use App\Models\Company;
use App\Models\Invoice;
use App\Models\Purchase\Invoice as PurchaseInvoice;
use App\Models\Transaction;
use App\Services\ExchangeRateService;
use App\Services\InvoiceService;
use App\Services\PurchaseService;
use Illuminate\Validation\ValidationException;

class TransactionObserver
{
    /**
     * Supplier invoices settled by transactions being force deleted, whose allocations the database removes with them.
     *
     * @var array<int, list<int>>
     */
    private static array $pendingPurchaseInvoiceIds = [];

    public function __construct(
        private ExchangeRateService $exchangeRateService,
        private InvoiceService $invoiceService,
        private PurchaseService $purchaseService,
    ) {}

    /**
     * A payment that settles supplier invoices keeps the amounts it settled: correcting them means deleting the
     * payment and registering it again.
     *
     * @throws ValidationException when the amount, currency, rate, type or supplier of a supplier payment changes
     */
    public function updating(Transaction $transaction): void
    {
        if (! $transaction->settlesPurchaseInvoices()) {
            return;
        }

        $changed = bccomp((string) $transaction->getOriginal('amount'), (string) $transaction->amount, 5) !== 0
            || bccomp((string) $transaction->getOriginal('exchange_rate'), (string) $transaction->exchange_rate, 6) !== 0
            || strtoupper((string) $transaction->getOriginal('currency')) !== strtoupper((string) $transaction->currency)
            || (int) $transaction->getOriginal('supplier_id') !== (int) $transaction->supplier_id
            || $transaction->getOriginal('type') !== $transaction->type;

        if ($changed) {
            throw ValidationException::withMessages([
                'amount' => __('The amount, currency, type and supplier of a supplier payment cannot change; delete it and register it again'),
            ]);
        }
    }

    /**
     * Transactions default to the currency of their account, or of the company, and keep the rate of the
     * moment their currency is set. Payments recompute the amount they settle in the invoice currency.
     *
     * @throws ValidationException when the company has no rate for the transaction currency
     */
    public function saving(Transaction $transaction): void
    {
        $company = Company::withTrashed()->find($transaction->company_id);

        if ($company === null) {
            return;
        }

        $companyCurrency = strtoupper((string) $company->currency);
        $accountCurrency = $transaction->bank_account_id
            ? Account::query()->where('company_id', $company->id)->whereKey($transaction->bank_account_id)->value('currency')
            : null;

        $isChosenCurrency = ! empty($transaction->currency) || $transaction->invoice_id !== null;
        $transaction->currency = strtoupper((string) ($transaction->currency ?: $accountCurrency ?: $companyCurrency));

        if ($transaction->currency === $companyCurrency) {
            $transaction->exchange_rate = '1.000000';
        } elseif ($transaction->getAttribute('exchange_rate') === null || ($transaction->isDirty('currency') && ! $transaction->isDirty('exchange_rate'))) {
            $transaction->exchange_rate = $this->rateOf($company, $transaction->currency, $isChosenCurrency);
        }

        if ($transaction->invoice_id !== null && $transaction->isDirty(['invoice_id', 'amount', 'currency', 'exchange_rate'])) {
            $invoice = Invoice::query()->ofCompany($company->id)->findOrFail($transaction->invoice_id);
            $transaction->invoice_amount = InvoiceService::settledAmount($invoice, (string) $transaction->amount, $transaction->currency, (string) $transaction->exchange_rate);
        }
    }

    /**
     * Keeps the paid amount and status of the invoices the transaction pays, before and after the change. Supplier
     * invoices count only paid payments, so a status change refreshes them too.
     */
    public function saved(Transaction $transaction): void
    {
        $this->refreshInvoices($transaction, [$transaction->invoice_id, $transaction->getOriginal('invoice_id')]);

        if ($transaction->wasChanged('status')) {
            $this->refreshPurchaseInvoices($transaction, $this->purchaseInvoiceIds($transaction));
        }
    }

    public function deleted(Transaction $transaction): void
    {
        $this->refreshInvoices($transaction, [$transaction->invoice_id]);
        $this->refreshPurchaseInvoices($transaction, $this->purchaseInvoiceIds($transaction));
    }

    public function restored(Transaction $transaction): void
    {
        $this->refreshInvoices($transaction, [$transaction->invoice_id]);
        $this->refreshPurchaseInvoices($transaction, $this->purchaseInvoiceIds($transaction));
    }

    public function forceDeleting(Transaction $transaction): void
    {
        self::$pendingPurchaseInvoiceIds[spl_object_id($transaction)] = $this->purchaseInvoiceIds($transaction);
    }

    public function forceDeleted(Transaction $transaction): void
    {
        $this->refreshInvoices($transaction, [$transaction->invoice_id]);

        $key = spl_object_id($transaction);
        $this->refreshPurchaseInvoices($transaction, self::$pendingPurchaseInvoiceIds[$key] ?? []);
        unset(self::$pendingPurchaseInvoiceIds[$key]);
    }

    /**
     * @return list<int>
     */
    private function purchaseInvoiceIds(Transaction $transaction): array
    {
        return $transaction->purchaseInvoices()->pluck('purchase_invoice.id')->map(fn ($id): int => (int) $id)->all();
    }

    /**
     * @param  list<int>  $purchaseInvoiceIds
     */
    private function refreshPurchaseInvoices(Transaction $transaction, array $purchaseInvoiceIds): void
    {
        if ($purchaseInvoiceIds === []) {
            return;
        }

        PurchaseInvoice::query()
            ->ofCompany((int) $transaction->company_id)
            ->whereIn('id', $purchaseInvoiceIds)
            ->get()
            ->each(fn (PurchaseInvoice $invoice) => $this->purchaseService->refreshPaymentStatus($invoice));
    }

    /**
     * @param  list<int|string|null>  $invoiceIds
     */
    private function refreshInvoices(Transaction $transaction, array $invoiceIds): void
    {
        $invoiceIds = array_values(array_unique(array_filter($invoiceIds)));

        if ($invoiceIds === []) {
            return;
        }

        Invoice::query()
            ->ofCompany((int) $transaction->company_id)
            ->whereIn('id', $invoiceIds)
            ->get()
            ->each(fn (Invoice $invoice) => $this->invoiceService->refreshPaymentStatus($invoice));
    }

    /**
     * A currency inherited from the account keeps rate 1 when the company has no rate for it, so expenses of
     * accounts in other currencies keep working; a chosen currency or a payment needs the rate.
     *
     * @throws ValidationException
     */
    private function rateOf(Company $company, string $currency, bool $isChosenCurrency): string
    {
        try {
            return $this->exchangeRateService->rate($company, $currency);
        } catch (ValidationException $exception) {
            if ($isChosenCurrency) {
                throw $exception;
            }

            return '1.000000';
        }
    }
}
