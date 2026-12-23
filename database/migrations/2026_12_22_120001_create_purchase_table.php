<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('purchase', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('company')->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained('branch')->restrictOnDelete();
            $table->foreignId('supplier_id')->constrained('supplier')->restrictOnDelete();
            $table->string('reference', 50)->nullable();
            $table->date('order_date');
            $table->char('currency', 3);
            $table->decimal('estimated_goods_amount', 18, 2)->nullable();
            $table->decimal('estimated_shipping_amount', 18, 2)->nullable();
            $table->string('status', 20);
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('user')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['company_id', 'status']);
            $table->index(['company_id', 'order_date']);
            $table->index(['company_id', 'supplier_id', 'reference']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('purchase');
    }
};
