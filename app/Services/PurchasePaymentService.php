<?php

declare(strict_types=1);

namespace App\Services;

use App\Helpers\CurrencyHelper;
use App\Models\Bank\Account;
use App\Models\Branch;
use App\Models\Company;
use App\Models\Purchase;
use App\Models\Purchase\Invoice as PurchaseInvoice;
use App\Models\Supplier;
use App\Models\Transaction;
use App\Models\Transaction\Category;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Payments to suppliers: one paid expense that settles open supplier invoices of one or more orders.
 */
class PurchasePaymentService
{
    public function __construct(
        private ExchangeRateService $exchangeRateService,
        private CashAccountService $cashAccountService,
        private PurchaseInvoiceService $purchaseInvoiceService,
    ) {}

    /**
     * Registers one paid expense transaction that settles several open invoices of the supplier, from one or more
     * orders. The payment amount is the sum of the settled amounts converted to the payment currency.
     *
     * @param  array{invoices: array<int|string, array{id: int|string, amount: string|float|int}>, payment_method: string, bank_account_id?: int|string|null, currency?: string|null, exchange_rate?: string|float|int|null, payment_date?: string|null, reference?: string|null, transaction_category_id?: int|string|null, attachment?: UploadedFile|null}  $data
     *
     * @throws ValidationException when the payment breaks a payment rule
     * @throws ModelNotFoundException when an invoice or account does not belong to the supplier company
     */
    public function register(Supplier $supplier, array $data): Transaction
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
                $this->ensurePayable($invoices[$settlement['id']], $supplier, $settlement['amount'], 'invoices.'.$index.'.amount');
            }

            $method = (string) $data['payment_method'];
            if (! array_key_exists($method, Transaction::PAYMENT_METHODS)) {
                throw ValidationException::withMessages(['payment_method' => __('The payment method is not valid')]);
            }

            $company = Company::withTrashed()->findOrFail($supplier->company_id);
            $orderCurrency = (string) $orderCurrencies->first();
            $currency = strtoupper((string) (($data['currency'] ?? null) ?: $orderCurrency));
            $exchangeRate = $this->exchangeRateService->resolveRate($company, $currency, $data['exchange_rate'] ?? null);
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

            $invoices->each(fn (PurchaseInvoice $invoice) => $this->purchaseInvoiceService->refreshPaymentStatus($invoice));

            return $transaction->load('purchaseInvoices');
        });
    }

    /**
     * The invoice belongs to the supplier, is open and its balance covers the amount.
     *
     * @throws ValidationException
     */
    private function ensurePayable(PurchaseInvoice $invoice, Supplier $supplier, string $amount, string $field): void
    {
        if ($invoice->purchase->supplier_id !== $supplier->id) {
            throw ValidationException::withMessages(['invoices' => __('Every invoice of the payment must belong to the same supplier')]);
        }

        if (! $invoice->isOpen()) {
            throw ValidationException::withMessages(['invoice' => __('Invoice :number cannot receive payments', ['number' => $invoice->supplier_invoice_number])]);
        }

        if (bccomp($amount, '0', 2) < 0) {
            throw ValidationException::withMessages([$field => __('The payment amount must be greater than zero')]);
        }

        if (bccomp($amount, $invoice->balance(), 2) > 0) {
            throw ValidationException::withMessages([$field => __('The payment exceeds the balance of invoice :number, which is :balance', [
                'number' => $invoice->supplier_invoice_number,
                'balance' => CurrencyHelper::formatIn($invoice->balance(), $invoice->purchase->currency),
            ])]);
        }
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
}
