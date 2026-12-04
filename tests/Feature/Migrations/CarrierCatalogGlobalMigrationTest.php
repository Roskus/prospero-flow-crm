<?php

declare(strict_types=1);

namespace Tests\Feature\Migrations;

use App\Enums\AssetType;
use App\Models\Asset;
use App\Models\Company;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Rebuilding the tables implicitly commits on MySQL, so this test runs without the
 * RefreshDatabase transaction and the next test migrates a fresh database.
 */
class CarrierCatalogGlobalMigrationTest extends TestCase
{
    /**
     * @return list<string|null>
     */
    protected function connectionsToTransact(): array
    {
        return [];
    }

    protected function tearDown(): void
    {
        RefreshDatabaseState::$migrated = false;

        parent::tearDown();
    }

    #[Test]
    public function the_per_company_table_is_recreated_global_and_devices_lose_their_carrier(): void
    {
        $this->createPerCompanyCarrierTable();
        $company = Company::factory()->create();
        $carrierId = DB::table('carrier')->insertGetId(['company_id' => $company->id, 'name' => 'Movistar', 'country_id' => 'es']);
        $asset = Asset::factory()->forCompany($company->id)->device(AssetType::Mobile, ['imei' => '356938035643809'])->create();
        DB::table('asset_device')->where('asset_id', $asset->id)->update(['carrier_id' => $carrierId]);

        $this->migration()->up();

        $this->assertFalse(Schema::hasColumn('carrier', 'company_id'));
        $this->assertSame(0, DB::table('carrier')->count());
        $this->assertNull(DB::table('asset_device')->where('asset_id', $asset->id)->value('carrier_id'));
        $this->assertTrue($this->hasDeviceCarrierForeignKey());
    }

    #[Test]
    public function a_retry_restores_a_missing_device_foreign_key(): void
    {
        Schema::table('asset_device', function (Blueprint $table) {
            $table->dropForeign(['carrier_id']);
        });

        $this->migration()->up();

        $this->assertTrue($this->hasDeviceCarrierForeignKey());
    }

    private function migration(): object
    {
        return require database_path('migrations/2026_12_04_131710_make_carrier_catalog_global.php');
    }

    private function createPerCompanyCarrierTable(): void
    {
        Schema::table('asset_device', function (Blueprint $table) {
            $table->dropForeign(['carrier_id']);
        });
        Schema::drop('carrier');
        Schema::create('carrier', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('company')->cascadeOnDelete();
            $table->string('name', 100);
            $table->string('country_id', 2)->nullable();
            $table->string('phone', 30)->nullable();
            $table->string('website')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
        Schema::table('asset_device', function (Blueprint $table) {
            $table->foreign('carrier_id')->references('id')->on('carrier')->nullOnDelete();
        });
    }

    private function hasDeviceCarrierForeignKey(): bool
    {
        return collect(Schema::getForeignKeys('asset_device'))
            ->contains(fn (array $foreignKey): bool => $foreignKey['columns'] === ['carrier_id']);
    }
}
