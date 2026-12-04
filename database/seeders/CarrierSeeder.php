<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Carrier;
use Illuminate\Database\Seeder;

/**
 * Loads the mobile carriers into the catalog shared by every company.
 * Carriers already in the catalog for that country, even deleted, are left as they are.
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
        'pa' => [
            ['name' => '+Móvil', 'website' => 'https://www.masmovilpanama.com'],
            ['name' => 'Tigo', 'website' => 'https://www.tigo.com.pa'],
        ],
    ];

    public function run(): void
    {
        $existing = Carrier::withTrashed()
            ->get(['name', 'country_id'])
            ->map(fn (Carrier $carrier): string => $this->key($carrier->name, $carrier->country_id))
            ->all();

        foreach (self::CARRIERS as $countryId => $carriers) {
            foreach ($carriers as $carrier) {
                if (in_array($this->key($carrier['name'], $countryId), $existing, true)) {
                    continue;
                }

                Carrier::create([...$carrier, 'country_id' => $countryId]);
            }
        }
    }

    private function key(string $name, ?string $countryId): string
    {
        return mb_strtolower($name).'|'.$countryId;
    }
}
