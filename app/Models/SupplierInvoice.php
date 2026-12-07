<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\SupplierInvoiceStatus;
use App\Models\Supplier\InvoiceItem;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Invoice received from a supplier: uploaded as a file, read by the supplier-invoice:process cron and turned into
 * an expense transaction once a person validates it.
 */
class SupplierInvoice extends Model
{
    use HasFactory;

    const string DISK = 'local';

    protected $table = 'supplier_invoice';

    protected $fillable = [
        'company_id',
        'uploaded_by',
        'file',
        'original_name',
        'file_hash',
        'status',
        'extractor',
        'supplier_id',
        'supplier_name',
        'supplier_vat',
        'invoice_number',
        'issue_date',
        'due_date',
        'currency',
        'subtotal',
        'tax_amount',
        'total',
        'raw_text',
        'error',
        'duplicate_of_id',
        'transaction_id',
        'processed_at',
        'validated_by',
        'validated_at',
    ];

    protected $casts = [
        'status' => SupplierInvoiceStatus::class,
        'issue_date' => 'date:Y-m-d',
        'due_date' => 'date:Y-m-d',
        'processed_at' => 'datetime',
        'validated_at' => 'datetime',
    ];

    protected $hidden = ['raw_text'];

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(InvoiceItem::class, 'supplier_invoice_id');
    }

    public function duplicateOf(): BelongsTo
    {
        return $this->belongsTo(SupplierInvoice::class, 'duplicate_of_id');
    }

    public function transaction(): BelongsTo
    {
        return $this->belongsTo(Transaction::class);
    }
}
