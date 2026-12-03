<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('supplier_contact', function (Blueprint $table) {
            $table->boolean('phone_verified')->nullable()->default(false)->after('phone');
            $table->boolean('mobile_verified')->nullable()->default(false)->after('mobile');
        });
    }

    public function down(): void
    {
        Schema::table('supplier_contact', function (Blueprint $table) {
            $table->dropColumn(['phone_verified', 'mobile_verified']);
        });
    }
};
