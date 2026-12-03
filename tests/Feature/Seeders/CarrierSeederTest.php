<?php

declare(strict_types=1);

namespace Tests\Feature\Seeders;

use App\Models\Branch;
use App\Models\Carrier;
use App\Models\Company;
use Database\Seeders\CarrierSeeder;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class CarrierSeederTest extends TestCase
{
    #[Test]
    public function it_loads_the_carriers_of_the_company_country_once(): void
    {
        $spanish = Company::factory()->create(['country_id' => 'es']);
        $argentine = Company::factory()->create(['country_id' => 'ar']);
        $mexican = Company::factory()->create(['country_id' => 'mx']);
        $british = Company::factory()->create(['country_id' => 'gb']);
        $panamanian = Company::factory()->create(['country_id' => 'pa']);
        $french = Company::factory()->create(['country_id' => 'fr']);

        $this->seed(CarrierSeeder::class);
        $this->seed(CarrierSeeder::class);

        $carriers = Carrier::query()->ofCompany($spanish->id)->get();
        $this->assertCount(count(CarrierSeeder::CARRIERS['es']), $carriers);
        $this->assertTrue($carriers->every(fn (Carrier $carrier): bool => $carrier->country_id === 'es'));
        $this->assertTrue($carriers->contains('name', 'Movistar'));
        $this->assertEqualsCanonicalizing(['Claro', 'Personal', 'Movistar', 'Tuenti'], Carrier::query()->ofCompany($argentine->id)->pluck('name')->all());
        $this->assertSame(['ar'], Carrier::query()->ofCompany($argentine->id)->distinct()->pluck('country_id')->all());
        $this->assertEqualsCanonicalizing(['Telcel', 'AT&T', 'Movistar'], Carrier::query()->ofCompany($mexican->id)->pluck('name')->all());
        $this->assertSame(count(CarrierSeeder::CARRIERS['gb']), Carrier::query()->ofCompany($british->id)->where('country_id', 'gb')->count());
        $this->assertEqualsCanonicalizing(['+Móvil', 'Tigo'], Carrier::query()->ofCompany($panamanian->id)->pluck('name')->all());
        $this->assertSame(0, Carrier::query()->ofCompany($french->id)->count());
    }

    #[Test]
    public function it_keeps_the_carriers_the_company_already_has_or_deleted(): void
    {
        $company = Company::factory()->create(['country_id' => 'es']);
        Carrier::factory()->forCompany($company)->create(['name' => 'MOVISTAR', 'phone' => '1004']);
        Carrier::factory()->forCompany($company)->create(['name' => 'Vodafone'])->delete();

        (new CarrierSeeder)->seedCompany($company);

        $this->assertSame(1, Carrier::query()->ofCompany($company->id)->whereIn('name', ['Movistar', 'MOVISTAR'])->count());
        $this->assertSame('1004', Carrier::query()->ofCompany($company->id)->where('name', 'MOVISTAR')->value('phone'));
        $this->assertFalse(Carrier::query()->ofCompany($company->id)->where('name', 'Vodafone')->exists());
        $this->assertSame(count(CarrierSeeder::CARRIERS['es']) - 2, Carrier::query()->ofCompany($company->id)->whereNotIn('name', ['MOVISTAR'])->count());
    }

    #[Test]
    public function a_carrier_of_another_country_does_not_block_the_seed(): void
    {
        $company = Company::factory()->create(['country_id' => 'es']);
        Carrier::factory()->forCompany($company)->create(['name' => 'Movistar', 'country_id' => 'ar']);

        (new CarrierSeeder)->seedCompany($company);

        $this->assertTrue(Carrier::query()->ofCompany($company->id)->where('name', 'Movistar')->where('country_id', 'es')->exists());
        $this->assertSame(2, Carrier::query()->ofCompany($company->id)->where('name', 'Movistar')->count());
    }

    #[Test]
    public function it_loads_the_estonian_carriers(): void
    {
        $estonian = Company::factory()->create(['country_id' => 'ee']);

        $this->seed(CarrierSeeder::class);

        $this->assertEqualsCanonicalizing(['Telia', 'Elisa', 'Tele2'], Carrier::query()->ofCompany($estonian->id)->where('country_id', 'ee')->pluck('name')->all());
    }

    #[Test]
    public function it_loads_the_carriers_of_every_country_with_an_active_branch(): void
    {
        $company = Company::factory()->create(['country_id' => 'fr']);
        Branch::factory()->forCompany($company)->create(['country_id' => 'ee']);
        Branch::factory()->forCompany($company)->create(['country_id' => 'ES']);
        Branch::factory()->forCompany($company)->create(['country_id' => 'ar'])->delete();

        $this->seed(CarrierSeeder::class);
        $this->seed(CarrierSeeder::class);

        $countries = Carrier::query()->ofCompany($company->id)->pluck('country_id');
        $this->assertSame(count(CarrierSeeder::CARRIERS['ee']), $countries->filter(fn (string $country): bool => $country === 'ee')->count());
        $this->assertSame(count(CarrierSeeder::CARRIERS['es']), $countries->filter(fn (string $country): bool => $country === 'es')->count());
        $this->assertEqualsCanonicalizing(['ee', 'es'], $countries->unique()->values()->all());
    }
}
