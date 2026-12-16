<?php

declare(strict_types=1);

namespace App\Models\Supplier;

use Illuminate\Database\Eloquent\Model;

class InvoiceItem extends Model
{
    protected $table = 'supplier_invoice_item';

    protected $fillable = ['description', 'quantity', 'unit_price', 'tax', 'amount'];
}
