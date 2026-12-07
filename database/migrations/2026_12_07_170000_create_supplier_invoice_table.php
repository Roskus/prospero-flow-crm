<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('supplier_invoice', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('company');
            $table->unsignedBigInteger('uploaded_by')->nullable();
            $table->string('file');
            $table->string('original_name');
            $table->char('file_hash', 64);
            $table->string('status', 20)->default('uploaded')->index();
            $table->string('extractor', 10)->nullable();
            $table->foreignId('supplier_id')->nullable()->constrained('supplier')->nullOnDelete();
            $table->string('supplier_name')->nullable();
            $table->string('supplier_vat', 20)->nullable();
            $table->string('invoice_number', 60)->nullable();
            $table->date('issue_date')->nullable();
            $table->date('due_date')->nullable();
            $table->char('currency', 3)->nullable();
            $table->decimal('subtotal', 18, 2)->nullable();
            $table->decimal('tax_amount', 18, 2)->nullable();
            $table->decimal('total', 18, 2)->nullable();
            $table->longText('raw_text')->nullable();
            $table->string('error')->nullable();
            $table->unsignedBigInteger('duplicate_of_id')->nullable();
            $table->unsignedBigInteger('transaction_id')->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->unsignedBigInteger('validated_by')->nullable();
            $table->timestamp('validated_at')->nullable();
            $table->timestamps();

            $table->unique(['company_id', 'file_hash']);
            $table->index(['company_id', 'supplier_vat', 'invoice_number']);
        });

        Schema::create('supplier_invoice_item', function (Blueprint $table) {
            $table->id();
            $table->foreignId('supplier_invoice_id')->constrained('supplier_invoice')->cascadeOnDelete();
            $table->string('description');
            $table->decimal('quantity', 12, 3)->nullable();
            $table->decimal('unit_price', 18, 5)->nullable();
            $table->decimal('tax', 5, 2)->nullable();
            $table->decimal('amount', 18, 2)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('supplier_invoice_item');
        Schema::dropIfExists('supplier_invoice');
    }
};
