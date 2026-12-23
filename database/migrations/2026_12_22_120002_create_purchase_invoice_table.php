<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('purchase_invoice', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_id')->constrained('purchase')->restrictOnDelete();
            $table->string('supplier_invoice_number', 50);
            $table->date('issue_date');
            $table->date('due_date')->nullable();
            $table->decimal('exchange_rate', 16, 6)->default(1);
            $table->decimal('subtotal', 18, 2)->default(0);
            $table->decimal('tax', 18, 2)->default(0);
            $table->decimal('total', 18, 2)->default(0);
            $table->decimal('paid_amount', 18, 2)->default(0);
            $table->string('status', 20);
            $table->boolean('stock_applied')->default(false);
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->string('attachment')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('user')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['status', 'due_date']);
            $table->index('supplier_invoice_number');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('purchase_invoice');
    }
};
