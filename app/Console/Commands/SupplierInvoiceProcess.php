<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\SupplierInvoiceStatus;
use App\Models\SupplierInvoice;
use App\Services\SupplierInvoice\SupplierInvoiceService;
use Illuminate\Console\Command;

/**
 * Reads the supplier invoices uploaded since the last run and leaves them pending validation (scheduled in
 * routes/console.php).
 */
class SupplierInvoiceProcess extends Command
{
    protected $signature = 'crm:supplier-invoice:process {--limit=50 : Invoices per run}';

    protected $description = 'Extract supplier, date, total and lines from the uploaded supplier invoices';

    public function handle(SupplierInvoiceService $service): int
    {
        $invoices = SupplierInvoice::where('status', SupplierInvoiceStatus::Uploaded)
            ->oldest('id')
            ->limit((int) $this->option('limit'))
            ->get();

        foreach ($invoices as $invoice) {
            $service->process($invoice);
            $this->line("#$invoice->id $invoice->original_name: {$invoice->status->value} ($invoice->extractor)");
        }
        $this->info("{$invoices->count()} invoices processed");

        return self::SUCCESS;
    }
}
