<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Purchase\Invoice as PurchaseInvoice;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use OpenApi\Attributes as OAT;

/**
 * @property int $id
 * @property int $company_id
 * @property int $branch_id
 * @property int $supplier_id
 * @property ?string $reference
 * @property Carbon $order_date
 * @property string $currency
 * @property ?string $estimated_goods_amount
 * @property ?string $estimated_shipping_amount
 * @property string $status
 * @property ?string $notes
 */
#[OAT\Schema(
    schema: 'Purchase',
    properties: [
        new OAT\Property(property: 'id', description: 'Purchase order ID', type: 'integer', example: 1),
        new OAT\Property(property: 'branch_id', description: 'Branch that placed the order', type: 'integer', example: 1),
        new OAT\Property(property: 'supplier_id', description: 'Supplier ID', type: 'integer', example: 1),
        new OAT\Property(property: 'reference', description: 'Order reference shown by the supplier and repeated on its invoices', type: 'string', example: 'PO-0037'),
        new OAT\Property(property: 'order_date', description: 'Order date', type: 'string', format: 'date', example: '2026-12-21'),
        new OAT\Property(property: 'currency', description: 'Order currency, shared by its invoices', type: 'string', example: 'GBP'),
        new OAT\Property(property: 'estimated_goods_amount', description: 'Goods amount quoted by the supplier', type: 'string', format: 'decimal', example: '12.10'),
        new OAT\Property(property: 'estimated_shipping_amount', description: 'Shipping amount quoted by the supplier', type: 'string', format: 'decimal', example: '9.08'),
        new OAT\Property(property: 'status', description: 'Order status', type: 'string', enum: ['open', 'paid', 'cancelled'], example: 'open'),
        new OAT\Property(property: 'notes', description: 'Notes', type: 'string'),
        new OAT\Property(property: 'invoices', description: 'Supplier invoices of the order', type: 'array', items: new OAT\Items(ref: '#/components/schemas/PurchaseInvoice')),
    ],
    type: 'object'
)]
class Purchase extends Model
{
    use HasFactory;
    use SoftDeletes;

    const string OPEN = 'open';

    const string PAID = 'paid';

    const string CANCELLED = 'cancelled';

    const array STATUSES = [self::OPEN, self::PAID, self::CANCELLED];

    protected $table = 'purchase';

    protected $fillable = [
        'company_id',
        'branch_id',
        'supplier_id',
        'reference',
        'order_date',
        'currency',
        'estimated_goods_amount',
        'estimated_shipping_amount',
        'status',
        'notes',
        'created_by',
    ];

    protected $hidden = [
        'company_id',
        'deleted_at',
    ];

    protected function casts(): array
    {
        return [
            'order_date' => 'date:Y-m-d',
            'estimated_goods_amount' => 'decimal:2',
            'estimated_shipping_amount' => 'decimal:2',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class)->withTrashed();
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class)->withTrashed();
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return HasMany<PurchaseInvoice, $this>
     */
    public function invoices(): HasMany
    {
        return $this->hasMany(PurchaseInvoice::class);
    }

    #[Scope]
    protected function ofCompany(Builder $query, int $companyId): void
    {
        $query->where('company_id', $companyId);
    }

    public function isOpen(): bool
    {
        return $this->status === self::OPEN;
    }

    public function isCancelled(): bool
    {
        return $this->status === self::CANCELLED;
    }

    /**
     * Invoices that count in the totals: every one but the cancelled.
     *
     * @return Collection<int, PurchaseInvoice>
     */
    public function activeInvoices(): Collection
    {
        return $this->invoices->reject(fn (PurchaseInvoice $invoice): bool => $invoice->isCancelled())->values();
    }

    /**
     * Sum of the totals of the non-cancelled invoices.
     */
    public function invoicedTotal(): string
    {
        return $this->activeInvoices()->reduce(fn (string $sum, PurchaseInvoice $invoice): string => bcadd($sum, (string) $invoice->total, 2), '0.00');
    }

    /**
     * Amount still owed for the confirmed invoices of the order.
     */
    public function balance(): string
    {
        return $this->activeInvoices()
            ->reject(fn (PurchaseInvoice $invoice): bool => $invoice->isDraft())
            ->reduce(fn (string $sum, PurchaseInvoice $invoice): string => bcadd($sum, $invoice->balance(), 2), '0.00');
    }

    public function hasEstimate(): bool
    {
        return $this->estimated_goods_amount !== null || $this->estimated_shipping_amount !== null;
    }

    /**
     * Goods plus shipping as quoted by the supplier, or null when nothing was quoted.
     */
    public function estimatedTotal(): ?string
    {
        if (! $this->hasEstimate()) {
            return null;
        }

        return bcadd((string) ($this->estimated_goods_amount ?? '0'), (string) ($this->estimated_shipping_amount ?? '0'), 2);
    }

    /**
     * Invoiced total minus the estimated total: positive when the supplier billed more than quoted.
     */
    public function estimateDifference(): ?string
    {
        $estimated = $this->estimatedTotal();

        return $estimated === null ? null : bcsub($this->invoicedTotal(), $estimated, 2);
    }

    public function hasOverdueInvoice(): bool
    {
        return $this->invoices->contains(fn (PurchaseInvoice $invoice): bool => $invoice->isOverdue());
    }

    /**
     * Orders can be cancelled or deleted while none of their invoices has been confirmed.
     */
    public function hasConfirmedInvoices(): bool
    {
        return $this->invoices()->whereIn('status', PurchaseInvoice::CONFIRMED_STATUSES)->exists();
    }

    /**
     * Purchase orders of a company matching the list filters.
     *
     * @param  array{supplier_id?: int|null, branch_id?: int|null, status?: string|null, search?: string|null, from?: string|null, to?: string|null}  $filters
     */
    public static function searchByCompany(int $companyId, array $filters = []): Builder
    {
        $status = $filters['status'] ?? null;
        $search = trim((string) ($filters['search'] ?? ''));

        return self::query()
            ->ofCompany($companyId)
            ->when(! empty($filters['supplier_id']), fn (Builder $query) => $query->where('supplier_id', (int) $filters['supplier_id']))
            ->when(! empty($filters['branch_id']), fn (Builder $query) => $query->where('branch_id', (int) $filters['branch_id']))
            ->when($search !== '', fn (Builder $query) => $query->where(function (Builder $query) use ($search): void {
                $query->where('reference', 'like', '%'.$search.'%')
                    ->orWhereHas('invoices', fn (Builder $invoices) => $invoices->where('supplier_invoice_number', 'like', '%'.$search.'%'));
            }))
            ->when(! empty($filters['from']), fn (Builder $query) => $query->whereDate('order_date', '>=', $filters['from']))
            ->when(! empty($filters['to']), fn (Builder $query) => $query->whereDate('order_date', '<=', $filters['to']))
            ->when($status === 'overdue', fn (Builder $query) => $query->whereHas('invoices', fn (Builder $invoices) => $invoices->overdue()))
            ->when(in_array($status, self::STATUSES, true), fn (Builder $query) => $query->where('status', $status))
            ->orderByDesc('order_date')
            ->orderByDesc('id');
    }

    public function getStatusLabel(): string
    {
        return match ($this->status) {
            self::OPEN => 'Open',
            self::PAID => 'Paid',
            self::CANCELLED => 'Cancelled',
            default => 'Unknown',
        };
    }

    public function getStatusBadgeClass(): string
    {
        return match ($this->status) {
            self::OPEN => 'primary',
            self::PAID => 'success',
            default => 'secondary',
        };
    }
}
