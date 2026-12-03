<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Contact;
use App\Models\Customer;
use App\Models\Lead;
use App\Models\Supplier\SupplierContact;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use libphonenumber\NumberParseException;
use libphonenumber\PhoneNumberUtil;

class PhoneValidatorCommand extends Command
{
    /**
     * Phone fields of each model and the flag that marks each one as verified.
     *
     * @var array<class-string<Model>, array<string, string>>
     */
    private const array FIELDS = [
        Lead::class => ['phone' => 'phone_verified', 'mobile' => 'mobile_verified', 'phone2' => 'phone2_verified'],
        Customer::class => ['phone' => 'phone_verified', 'mobile' => 'mobile_verified', 'phone2' => 'phone2_verified'],
        Contact::class => ['phone' => 'phone_verified', 'mobile' => 'mobile_verified'],
        SupplierContact::class => ['phone' => 'phone_verified', 'mobile' => 'mobile_verified'],
    ];

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'crm:phone:validate';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Validate the phone numbers of leads, customers, contacts and supplier contacts';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $phoneUtil = PhoneNumberUtil::getInstance();

        foreach (self::FIELDS as $model => $fields) {
            foreach ($fields as $field => $verificationField) {
                $validated = $this->validateField($model, $phoneUtil, $field, $verificationField);
                $this->info(class_basename($model)." validated {$field}: {$validated}");
            }
        }

        return self::SUCCESS;
    }

    /**
     * @param  class-string<Model>  $model
     */
    private function validateField(string $model, PhoneNumberUtil $phoneUtil, string $field, string $verificationField): int
    {
        $records = $model::query()
            ->with('company')
            ->whereNotNull($field)
            ->where($field, '!=', '')
            ->where(fn (Builder $query) => $query->where($verificationField, false)->orWhereNull($verificationField))
            ->lazyById();
        $validated = 0;

        foreach ($records as $record) {
            try {
                $number = $phoneUtil->parse((string) $record->getAttribute($field), $this->region($record));
                if ($phoneUtil->isValidNumber($number)) {
                    $record->setAttribute($verificationField, true);
                    $record->timestamps = false;
                    $record->save();
                    $validated++;
                }
            } catch (NumberParseException) {
                $this->error("Error parsing {$field} of ".class_basename($model)." ID {$record->getKey()}");
            }
        }

        return $validated;
    }

    /**
     * Country used to read numbers without an international prefix: the record's own, or else its company's.
     */
    private function region(Model $record): string
    {
        $countryId = (string) $record->getAttribute('country_id');

        if (strlen($countryId) !== 2) {
            $countryId = (string) $record->getRelationValue('company')?->getAttribute('country_id');
        }

        return strtoupper($countryId);
    }
}
