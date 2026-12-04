<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Carriers become one catalog shared by every company. The per-company table held no data in use,
 * so it is recreated empty and devices lose their carrier. The deploy loads the catalog with CarrierSeeder.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('carrier', 'company_id')) {
            return;
        }

        Schema::table('asset_device', function (Blueprint $table) {
            $table->dropForeign(['carrier_id']);
        });
        DB::table('asset_device')->update(['carrier_id' => null]);

        Schema::drop('carrier');
        Schema::create('carrier', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100);
            $table->string('country_id', 2)->nullable(); // Squire\Models\Country->code_2 ISO 3166-1 alpha-2 country code
            $table->string('phone', 30)->nullable();
            $table->string('website')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['country_id', 'name']);
        });

        Schema::table('asset_device', function (Blueprint $table) {
            $table->foreign('carrier_id')->references('id')->on('carrier')->nullOnDelete();
        });
    }

    /**
     * The per-company catalog is not restored.
     */
    public function down(): void
    {
        //
    }
};
