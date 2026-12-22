<?php

declare(strict_types=1);

namespace App\Models\Purchase;

use App\Models\Purchase;
use App\Models\Transaction;
use App\Models\User;
use App\Services\ExchangeRateService;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use OpenApi\Attributes as OAT;

/**
 * @property int $id
 * @property int $purchase_id
 * @property string $supplier_invoice_number
 * @property Carbon $issue_date
 * @property ?Carbon $due_date
 * @property string $exchange_rate
 * @property string $subtotal
 * @property string $tax
 * @property string $total
 * @property string $paid_amount
 * @property string $status
 * @property bool $stock_applied
 * @property ?Carbon $confirmed_at
 * @property ?Carbon $cancelled_at
 * @property ?string $attachment
 * @property-read Purchase $purchase
 * @property-read string $amount_due
 * @property-read bool $is_past_due
 */
#[OAT\Schema(
    schema: 'PurchaseInvoice',
    properties: [
        new OAT\Property(property: 'id', description: 'Supplier invoice ID', type: 'integer', example: 1),
        new OAT\Property(property: 'purchase_id', description: 'Purchase order ID', type: 'integer', example: 1),
        new OAT\Property(property: 'supplier_invoice_number', description: 'Invoice number given by the supplier', type: 'string', example: '23088791'),
        new OAT\Property(property: 'issue_date', description: 'Issue date', type: 'string', format: 'date', example: '2026-12-21'),
        new OAT\Property(property: 'due_date', description: 'Due date', type: 'string', format: 'date', example: '2027-01-20'),
        new OAT\Property(property: 'exchange_rate', description: 'Units of the company currency per unit of the order currency', type: 'string', example: '1.000000'),
        new OAT\Property(property: 'subtotal', description: 'Sum of the line subtotals, without taxes', type: 'string', format: 'decimal', example: '10.00'),
        new OAT\Property(property: 'tax', description: 'Sum of the line taxes', type: 'string', format: 'decimal', example: '2.10'),
        new OAT\Property(property: 'total', description: 'Total including taxes', type: 'string', format: 'decimal', example: '12.10'),
        new OAT\Property(property: 'paid_amount', description: 'Amount paid in the order currency', type: 'string', format: 'decimal', example: '7.10'),
        new OAT\Property(property: 'status', description: 'Invoice status', type: 'string', enum: ['draft', 'confirmed', 'partially_paid', 'paid', 'cancelled'], example: 'partially_paid'),
        new OAT\Property(property: 'amount_due', description: 'Amount still owed in the order currency', type: 'string', format: 'decimal', example: '5.00'),
        new OAT\Property(property: 'is_past_due', description: 'Whether the due date has passed with an amount still owed', type: 'boolean', example: false),
        new OAT\Property(property: 'items', description: 'Invoice lines', type: 'array', items: new OAT\Items(ref: '#/components/schemas/PurchaseInvoiceItem')),
    ],
    type: 'object'
)]
class Invoice extends Model
{
    use HasFactory;
    use SoftDeletes;

    const string DRAFT = 'draft';

    const string CONFIRMED = 'confirmed';

    const string PARTIALLY_PAID = 'partially_paid';

    const string PAID = 'paid';

    const string CANCELLED = 'cancelled';

    const array STATUSES = [self::DRAFT, self::CONFIRMED, self::PARTIALLY_PAID, self::PAID, self::CANCELLED];

    /**
     * Statuses of an invoice that is owed to the supplier.
     */
    const array OPEN_STATUSES = [self::CONFIRMED, self::PARTIALLY_PAID];

    /**
     * Statuses reached by confirming the invoice.
     */
    const array CONFIRMED_STATUSES = [self::CONFIRMED, self::PARTIALLY_PAID, self::PAID];

    protected $table = 'purchase_invoice';

    protected $fillable = [
        'purchase_id',
        'supplier_invoice_number',
        'issue_date',
        'due_date',
        'exchange_rate',
        'subtotal',
        'tax',
        'total',
        'paid_amount',
        'status',
        'stock_applied',
        'confirmed_at',
        'cancelled_at',
        'attachment',
        'created_by',
    ];

    protected $hidden = [
        'deleted_at',
        'attachment',
    ];

    /**
     * Derived values the API returns with each invoice.
     *
     * @var list<string>
     */
    protected $appends = ['amount_due', 'is_past_due'];

    protected function casts(): array
    {
        return [
            'issue_date' => 'date:Y-m-d',
            'due_date' => 'date:Y-m-d',
            'exchange_rate' => 'decimal:6',
            'subtotal' => 'decimal:2',
            'tax' => 'decimal:2',
            'total' => 'decimal:2',
            'paid_amount' => 'decimal:2',
            'stock_applied' => 'boolean',
            'confirmed_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    public function purchase(): BelongsTo
    {
        return $this->belongsTo(Purchase::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return HasMany<InvoiceItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(InvoiceItem::class, 'purchase_invoice_id');
    }

    /**
     * Payments are the expense transactions that settle part of the invoice; the pivot keeps the amount settled.
     *
     * @return BelongsToMany<Transaction, $this>
     */
    public function payments(): BelongsToMany
    {
        return $this->belongsToMany(Transaction::class, 'purchase_payment', 'purchase_invoice_id', 'transaction_id')
            ->withPivot('amount')
            ->withTimestamps();
    }

    /**
     * Invoices whose order belongs to the company.
     */
    #[Scope]
    protected function ofCompany(Builder $query, int $companyId): void
    {
        $query->whereHas('purchase', fn (Builder $purchase) => $purchase->where('company_id', $companyId));
    }

    #[Scope]
    protected function overdue(Builder $query): void
    {
        $query->whereIn('status', self::OPEN_STATUSES)
            ->whereNotNull('due_date')
            ->whereDate('due_date', '<', today());
    }

    public function isDraft(): bool
    {
        return $this->status === self::DRAFT;
    }

    public function isCancelled(): bool
    {
        return $this->status === self::CANCELLED;
    }

    public function isOpen(): bool
    {
        return in_array($this->status, self::OPEN_STATUSES, true);
    }

    public function hasPayments(): bool
    {
        return $this->payments()->exists();
    }

    /**
     * Amount still owed in the order currency.
     */
    public function balance(): string
    {
        return bcsub((string) $this->total, (string) $this->paid_amount, 2);
    }

    /**
     * @return Attribute<string, never>
     */
    protected function amountDue(): Attribute
    {
        return Attribute::get(fn (): string => $this->balance());
    }

    /**
     * @return Attribute<bool, never>
     */
    protected function isPastDue(): Attribute
    {
        return Attribute::get(fn (): bool => $this->isOverdue());
    }

    /**
     * Overdue depends on today's date, so it is derived instead of stored.
     */
    public function isOverdue(): bool
    {
        return $this->isOpen()
            && $this->due_date !== null
            && $this->due_date->lt(today())
            && bccomp($this->balance(), '0', 2) > 0;
    }

    /**
     * Total converted to the company currency with the invoice rate.
     */
    public function totalInCompanyCurrency(): string
    {
        return ExchangeRateService::round(bcmul((string) $this->total, (string) $this->exchange_rate, 10));
    }

    public function getStatusLabel(): string
    {
        return match ($this->status) {
            self::DRAFT => 'Draft',
            self::CONFIRMED => 'Confirmed',
            self::PARTIALLY_PAID => 'Partially paid',
            self::PAID => 'Paid',
            self::CANCELLED => 'Cancelled',
            default => 'Unknown',
        };
    }

    public function getStatusBadgeClass(): string
    {
        return match ($this->status) {
            self::DRAFT => 'secondary',
            self::CONFIRMED => 'primary',
            self::PARTIALLY_PAID => 'warning',
            self::PAID => 'success',
            default => 'secondary',
        };
    }
}
