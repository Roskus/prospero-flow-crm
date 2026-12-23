<?php

declare(strict_types=1);

namespace App\Models\Purchase;

use App\Models\Product;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use OpenApi\Attributes as OAT;

/**
 * @property int $id
 * @property int $purchase_invoice_id
 * @property ?int $product_id
 * @property string $description
 * @property string $quantity
 * @property string $unit_cost
 * @property string $discount
 * @property string $tax
 * @property string $subtotal
 * @property string $tax_amount
 * @property string $total
 */
#[OAT\Schema(
    schema: 'PurchaseInvoiceItem',
    properties: [
        new OAT\Property(property: 'id', description: 'Line ID', type: 'integer', example: 1),
        new OAT\Property(property: 'product_id', description: 'Product, empty on free-text lines such as shipping', type: 'integer', example: 1),
        new OAT\Property(property: 'description', description: 'Line description', type: 'string', example: 'Book'),
        new OAT\Property(property: 'quantity', description: 'Quantity', type: 'string', format: 'decimal', example: '1.000'),
        new OAT\Property(property: 'unit_cost', description: 'Unit cost without taxes', type: 'string', format: 'decimal', example: '22.00000'),
        new OAT\Property(property: 'discount', description: 'Discount percentage', type: 'string', format: 'decimal', example: '45.00'),
        new OAT\Property(property: 'tax', description: 'Tax percentage', type: 'string', format: 'decimal', example: '0.00'),
        new OAT\Property(property: 'subtotal', description: 'Quantity × unit cost minus the discount, rounded', type: 'string', format: 'decimal', example: '12.10'),
        new OAT\Property(property: 'tax_amount', description: 'Subtotal × tax percentage, rounded', type: 'string', format: 'decimal', example: '0.00'),
        new OAT\Property(property: 'total', description: 'Subtotal plus taxes', type: 'string', format: 'decimal', example: '12.10'),
    ],
    type: 'object'
)]
final class InvoiceItem extends Model
{
    use HasFactory;

    protected $table = 'purchase_invoice_item';

    protected $fillable = [
        'purchase_invoice_id',
        'product_id',
        'description',
        'quantity',
        'unit_cost',
        'discount',
        'tax',
        'subtotal',
        'tax_amount',
        'total',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:3',
            'unit_cost' => 'decimal:5',
            'discount' => 'decimal:2',
            'tax' => 'decimal:2',
            'subtotal' => 'decimal:2',
            'tax_amount' => 'decimal:2',
            'total' => 'decimal:2',
        ];
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class, 'purchase_invoice_id');
    }

    /**
     * The product may be deleted later; the line keeps its own description.
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    /**
     * Unit cost after the discount and before taxes, the cost the product gets on confirmation.
     */
    public function netUnitCost(): string
    {
        return bcsub((string) $this->unit_cost, bcdiv(bcmul((string) $this->unit_cost, (string) $this->discount, 10), '100', 10), 10);
    }
}
