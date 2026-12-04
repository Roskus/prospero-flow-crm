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
            $phone = (string) $record->getAttribute($field);

            try {
                if ($phoneUtil->isValidNumber($phoneUtil->parse($phone, $this->region($record, $phoneUtil)))) {
                    $validated += $this->markVerified($model, $record->getKey(), $field, $phone, $verificationField);
                }
            } catch (NumberParseException) {
                $this->error("Error parsing {$field} of ".class_basename($model)." ID {$record->getKey()}");
            }
        }

        return $validated;
    }

    /**
     * Marks the phone as verified only if it is still the number that was validated: a user may have
     * changed it since the record was read. Written without touching the last update date.
     *
     * @param  class-string<Model>  $model
     */
    private function markVerified(string $model, mixed $key, string $field, string $phone, string $verificationField): int
    {
        return $model::query()->whereKey($key)->where($field, $phone)->toBase()->update([$verificationField => true]);
    }

    /**
     * Country used to read numbers without an international prefix: the record's own, or else its company's
     * when the record has none or one the phone library does not know, such as a mistyped import.
     */
    private function region(Model $record, PhoneNumberUtil $phoneUtil): string
    {
        $region = strtoupper((string) $record->getAttribute('country_id'));

        if (! in_array($region, $phoneUtil->getSupportedRegions(), true)) {
            $region = strtoupper((string) $record->getRelationValue('company')?->getAttribute('country_id'));
        }

        return $region;
    }
}
