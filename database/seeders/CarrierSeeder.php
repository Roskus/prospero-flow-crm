<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Branch;
use App\Models\Carrier;
use App\Models\Company;
use App\Services\AssetService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Loads into each company's catalog the mobile carriers of every country where it has its head
 * office or a branch. Carriers the company already has in that country (or without country), or
 * deleted, are left as they are.
 *
 * php artisan db:seed --class=CarrierSeeder
 */
class CarrierSeeder extends Seeder
{
    /**
     * Mobile carriers by ISO 3166-1 alpha-2 country code.
     *
     * @var array<string, list<array{name: string, website: ?string}>>
     */
    const array CARRIERS = [
        'es' => [
            ['name' => 'Movistar', 'website' => 'https://www.movistar.es'],
            ['name' => 'Orange', 'website' => 'https://www.orange.es'],
            ['name' => 'Vodafone', 'website' => 'https://www.vodafone.es'],
            ['name' => 'Digi', 'website' => 'https://www.digimobil.es'],
            ['name' => 'Yoigo', 'website' => 'https://www.yoigo.com'],
            ['name' => 'Jazztel', 'website' => 'https://www.jazztel.com'],
            ['name' => 'Simyo', 'website' => 'https://www.simyo.es'],
            ['name' => 'Pepephone', 'website' => 'https://www.pepephone.com'],
            ['name' => 'O2', 'website' => 'https://o2online.es'],
            ['name' => 'Lowi', 'website' => 'https://www.lowi.es'],
            ['name' => 'Lebara', 'website' => 'https://www.lebara.es'],
            ['name' => 'Lycamobile', 'website' => 'https://www.lycamobile.es'],
            ['name' => 'Lobster', 'website' => null],
        ],
        'ar' => [
            ['name' => 'Claro', 'website' => 'https://www.claro.com.ar'],
            ['name' => 'Personal', 'website' => 'https://www.personal.com.ar'],
            ['name' => 'Movistar', 'website' => 'https://www.movistar.com.ar'],
            ['name' => 'Tuenti', 'website' => 'https://www.tuenti.com.ar'],
        ],
        'mx' => [
            ['name' => 'Telcel', 'website' => 'https://www.telcel.com'],
            ['name' => 'AT&T', 'website' => 'https://www.att.com.mx'],
            ['name' => 'Movistar', 'website' => 'https://www.movistar.com.mx'],
        ],
        'gb' => [
            ['name' => 'EE', 'website' => 'https://ee.co.uk'],
            ['name' => 'O2', 'website' => 'https://www.o2.co.uk'],
            ['name' => 'Vodafone', 'website' => 'https://www.vodafone.co.uk'],
            ['name' => 'Three', 'website' => 'https://www.three.co.uk'],
            ['name' => '1pMobile', 'website' => null],
            ['name' => 'Lyca Mobile', 'website' => 'https://www.lycamobile.co.uk'],
            ['name' => 'spusu', 'website' => 'https://www.spusu.co.uk'],
            ['name' => 'Utility Warehouse', 'website' => 'https://www.uw.co.uk'],
            ['name' => 'giffgaff', 'website' => 'https://www.giffgaff.com'],
            ['name' => 'Sky Mobile', 'website' => 'https://www.sky.com/mobile'],
            ['name' => 'Tesco Mobile', 'website' => 'https://www.tescomobile.com'],
            ['name' => 'Asda Mobile', 'website' => 'https://www.asdamobile.co.uk'],
            ['name' => 'iD Mobile', 'website' => 'https://www.idmobile.co.uk'],
            ['name' => 'Lebara', 'website' => 'https://www.lebara.co.uk'],
            ['name' => 'SMARTY', 'website' => 'https://smarty.co.uk'],
            ['name' => 'Talkmobile', 'website' => 'https://www.talkmobile.co.uk'],
            ['name' => 'VOXI', 'website' => 'https://www.voxi.co.uk'],
        ],
        'ee' => [
            ['name' => 'Telia', 'website' => 'https://www.telia.ee'],
            ['name' => 'Elisa', 'website' => 'https://www.elisa.ee'],
            ['name' => 'Tele2', 'website' => 'https://tele2.ee'],
        ],
        'pa' => [
            ['name' => '+Móvil', 'website' => 'https://www.masmovilpanama.com'],
            ['name' => 'Tigo', 'website' => 'https://www.tigo.com.pa'],
        ],
    ];

    public function run(): void
    {
        Company::query()->each(fn (Company $company) => $this->seedCompany($company));
    }

    /**
     * Runs under the same company lock as the carrier form, so a deploy seeding while a user
     * saves a carrier cannot create the same carrier twice.
     */
    public function seedCompany(Company $company): void
    {
        DB::transaction(function () use ($company): void {
            app(AssetService::class)->lockCompany($company->id);
            $this->seedLockedCompany($company);
        });
    }

    private function seedLockedCompany(Company $company): void
    {
        foreach ($this->countriesOf($company) as $countryId) {
            $this->seedCountry($company, $countryId);
        }
    }

    /**
     * Countries of the head office and of the active branches that have carriers to load.
     *
     * @return list<string>
     */
    private function countriesOf(Company $company): array
    {
        return Branch::query()->ofCompany($company->id)->pluck('country_id')
            ->push($company->country_id)
            ->map(fn (?string $countryId): string => strtolower((string) $countryId))
            ->filter(fn (string $countryId): bool => isset(self::CARRIERS[$countryId]))
            ->unique()
            ->values()
            ->all();
    }

    private function seedCountry(Company $company, string $countryId): void
    {
        $existing = Carrier::withTrashed()
            ->ofCompany($company->id)
            ->where(fn (Builder $query) => $query->where('country_id', $countryId)->orWhereNull('country_id'))
            ->pluck('name')
            ->map(fn (string $name): string => mb_strtolower($name))
            ->all();

        foreach (self::CARRIERS[$countryId] as $carrier) {
            if (in_array(mb_strtolower($carrier['name']), $existing, true)) {
                continue;
            }

            Carrier::create([...$carrier, 'company_id' => $company->id, 'country_id' => $countryId]);
        }
    }
}
