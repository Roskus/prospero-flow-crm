<?php

declare(strict_types=1);

namespace App\Services\SupplierInvoice;

use App\Enums\SupplierInvoiceStatus;
use App\Models\Supplier;
use App\Models\SupplierInvoice;
use App\Models\Transaction;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

class SupplierInvoiceService
{
    public function __construct(private readonly InvoiceReader $reader) {}

    /**
     * Stores an uploaded file for the cron. The same file twice is never stored again: returns null.
     */
    public function upload(UploadedFile $file, int $companyId, int $userId): ?SupplierInvoice
    {
        $hash = hash_file('sha256', $file->getRealPath());
        if (SupplierInvoice::where('company_id', $companyId)->where('file_hash', $hash)->exists()) {
            return null;
        }

        return SupplierInvoice::create([
            'company_id' => $companyId,
            'uploaded_by' => $userId,
            'file' => $file->store("supplier-invoices/$companyId", SupplierInvoice::DISK),
            'original_name' => $file->getClientOriginalName(),
            'file_hash' => $hash,
            'status' => SupplierInvoiceStatus::Uploaded,
        ]);
    }

    /**
     * Reads the file, matches the supplier by NIF, looks for duplicates and leaves the invoice pending validation.
     */
    public function process(SupplierInvoice $invoice): void
    {
        try {
            $data = $this->reader->read(Storage::disk(SupplierInvoice::DISK)->path($invoice->file), $invoice->company?->vat);
            $items = Arr::pull($data, 'items', []);
            $invoice->fill(array_filter($data, fn ($value) => $value !== null && $value !== ''));
            $invoice->invoice_number = $invoice->invoice_number ? mb_strtoupper(trim($invoice->invoice_number)) : null;
            $invoice->supplier_id = $this->findSupplier($invoice)?->id;
            $invoice->supplier_name = $invoice->supplier?->name ?? $invoice->supplier_name;
            $invoice->duplicate_of_id = $this->findDuplicate($invoice)?->id;
            $missing = array_keys(array_filter(Arr::only($invoice->getAttributes(), ['supplier_vat', 'issue_date', 'total']), fn ($value) => empty($value)));
            $invoice->status = match (true) {
                $invoice->duplicate_of_id !== null || $this->findTransaction($invoice) !== null => SupplierInvoiceStatus::Duplicate,
                empty($invoice->raw_text) && $invoice->extractor !== 'xml' && empty($invoice->total) => SupplierInvoiceStatus::Failed,
                default => SupplierInvoiceStatus::Pending,
            };
            $invoice->error = match ($invoice->status) {
                SupplierInvoiceStatus::Duplicate => __('Already registered'),
                SupplierInvoiceStatus::Failed => __('No text could be read from the file'),
                default => $missing ? __('Not detected').': '.implode(', ', $missing) : null,
            };
            $invoice->processed_at = now();

            DB::transaction(function () use ($invoice, $items) {
                $invoice->save();
                $invoice->items()->delete();
                $invoice->items()->createMany(array_filter($items, fn (array $item) => ! empty($item['description'])));
            });
        } catch (Throwable $exception) {
            $invoice->refresh()->update(['status' => SupplierInvoiceStatus::Failed, 'error' => mb_substr($exception->getMessage(), 0, 255), 'processed_at' => now()]);
        }
    }

    /**
     * Turns the invoice into a pending-payment expense, creating the supplier first when asked to.
     *
     * @param  array<int, array<string, mixed>>  $items
     */
    public function validate(SupplierInvoice $invoice, array $data, array $items, bool $createSupplier, int $userId): Transaction
    {
        return DB::transaction(function () use ($invoice, $data, $items, $createSupplier, $userId) {
            $invoice->fill(Arr::except($data, ['transaction_category_id']));
            $invoice->supplier_name = Supplier::find($invoice->supplier_id)?->name ?? $invoice->supplier_name;
            if ($createSupplier && ! $invoice->supplier_id) {
                $invoice->supplier_id = Supplier::create([
                    'company_id' => $invoice->company_id,
                    'name' => $invoice->supplier_name,
                    'business_name' => $invoice->supplier_name,
                    'vat' => $invoice->supplier_vat,
                ])->id;
            }
            $attachment = "accounting/$invoice->company_id/".basename($invoice->file);
            Storage::disk('public')->put($attachment, Storage::disk(SupplierInvoice::DISK)->get($invoice->file));

            $transaction = Transaction::create([
                'company_id' => $invoice->company_id,
                'type' => Transaction::EXPENSE,
                'status' => Transaction::PENDING,
                'name' => mb_substr(trim(__('Invoice').' '.$invoice->invoice_number.' - '.$invoice->supplier_name), 0, 80),
                'issue_date' => $invoice->issue_date,
                'due_date' => $invoice->due_date,
                'amount' => $invoice->total,
                'currency' => $invoice->currency,
                'reference' => $invoice->invoice_number,
                'supplier_id' => $invoice->supplier_id,
                'transaction_category_id' => $data['transaction_category_id'] ?? null,
                'notes' => implode("\n", array_column($items, 'description')) ?: null,
                'attachment' => $attachment,
            ]);

            $invoice->items()->delete();
            $invoice->items()->createMany($items);
            $invoice->fill([
                'status' => SupplierInvoiceStatus::Validated,
                'transaction_id' => $transaction->id,
                'validated_by' => $userId,
                'validated_at' => now(),
                'error' => null,
            ])->save();

            return $transaction;
        });
    }

    public function findSupplier(SupplierInvoice $invoice): ?Supplier
    {
        return $invoice->supplier_vat
            ? Supplier::where('company_id', $invoice->company_id)
                ->whereRaw("REPLACE(REPLACE(REPLACE(UPPER(vat), ' ', ''), '-', ''), '.', '') IN (?, ?)", [$invoice->supplier_vat, 'ES'.$invoice->supplier_vat])
                ->first()
            : null;
    }

    /**
     * Another invoice of the same supplier with the same number, or with the same date and total.
     */
    private function findDuplicate(SupplierInvoice $invoice): ?SupplierInvoice
    {
        $byDateAndTotal = $invoice->issue_date && $invoice->total;

        return $invoice->supplier_vat && ($invoice->invoice_number || $byDateAndTotal)
            ? SupplierInvoice::where('company_id', $invoice->company_id)
                ->whereKeyNot($invoice->id)
                ->where('status', '!=', SupplierInvoiceStatus::Rejected)
                ->where('supplier_vat', $invoice->supplier_vat)
                ->where(fn ($query) => $query
                    ->when($invoice->invoice_number, fn ($query) => $query->where('invoice_number', $invoice->invoice_number))
                    ->when($byDateAndTotal, fn ($query) => $query->orWhere(fn ($query) => $query
                        ->whereDate('issue_date', $invoice->issue_date)
                        ->where('total', $invoice->total))))
                ->oldest('id')
                ->first()
            : null;
    }

    /**
     * Expense already entered by hand in accounting with the invoice number as reference.
     */
    private function findTransaction(SupplierInvoice $invoice): ?Transaction
    {
        return $invoice->supplier_id && $invoice->invoice_number
            ? Transaction::where('company_id', $invoice->company_id)
                ->where('type', Transaction::EXPENSE)
                ->where('supplier_id', $invoice->supplier_id)
                ->where('reference', $invoice->invoice_number)
                ->first()
            : null;
    }
}
