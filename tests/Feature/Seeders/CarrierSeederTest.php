<?php

declare(strict_types=1);

namespace Tests\Feature\Seeders;

use App\Models\Carrier;
use Database\Seeders\CarrierSeeder;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class CarrierSeederTest extends TestCase
{
    #[Test]
    public function it_loads_the_catalog_once(): void
    {
        $this->seed(CarrierSeeder::class);
        $this->seed(CarrierSeeder::class);

        $this->assertSame(array_sum(array_map('count', CarrierSeeder::CARRIERS)), Carrier::query()->count());
        $this->assertSame(count(CarrierSeeder::CARRIERS['es']), Carrier::query()->where('country_id', 'es')->count());
        $this->assertEqualsCanonicalizing(['Claro', 'Personal', 'Movistar', 'Tuenti'], Carrier::query()->where('country_id', 'ar')->pluck('name')->all());
        $this->assertEqualsCanonicalizing(['Telia', 'Elisa', 'Tele2'], Carrier::query()->where('country_id', 'ee')->pluck('name')->all());
        $this->assertEqualsCanonicalizing(['+Móvil', 'Tigo'], Carrier::query()->where('country_id', 'pa')->pluck('name')->all());
        $this->assertSame(3, Carrier::query()->where('name', 'Movistar')->count());
    }

    #[Test]
    public function it_keeps_the_carriers_already_in_the_catalog_or_deleted(): void
    {
        Carrier::factory()->create(['name' => 'MOVISTAR', 'country_id' => 'es', 'phone' => '1004']);
        Carrier::factory()->create(['name' => 'Vodafone', 'country_id' => 'es'])->delete();

        $this->seed(CarrierSeeder::class);

        $this->assertSame(1, Carrier::query()->where('country_id', 'es')->whereIn('name', ['Movistar', 'MOVISTAR'])->count());
        $this->assertSame('1004', Carrier::query()->where('name', 'MOVISTAR')->value('phone'));
        $this->assertFalse(Carrier::query()->where('country_id', 'es')->where('name', 'Vodafone')->exists());
        $this->assertTrue(Carrier::query()->where('country_id', 'gb')->where('name', 'Vodafone')->exists());
    }
}
