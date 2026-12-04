<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\EmailVerificationStatus;
use App\Models\Contact;
use App\Models\Customer;
use App\Models\Lead;
use App\Models\Supplier\SupplierContact;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Validator;

class EmailValidatorCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'crm:email:validate';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Validate all CRM emails for each contact';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        foreach ([Lead::class, Customer::class, Contact::class, SupplierContact::class] as $model) {
            $records = $model::whereNotNull('email')
                ->whereIn('email_verified', [EmailVerificationStatus::Pending, EmailVerificationStatus::Invalid])
                ->get();

            foreach ($records as $record) {
                $email = (string) $record->email;
                $isValid = Validator::make(['email' => $email], ['email' => 'email:rfc,dns'])->passes();

                $this->saveStatus($model, $record->getKey(), $email, $isValid ? EmailVerificationStatus::Valid : EmailVerificationStatus::Invalid);
            }

            $this->info(class_basename($model).": {$records->count()} emails validated.");
        }

        return Command::SUCCESS;
    }

    /**
     * Saves the result only if the stored email is still the one that was validated: a user may have
     * changed it since the record was read. Written without touching the last update date.
     *
     * @param  class-string<Model>  $model
     */
    private function saveStatus(string $model, mixed $key, string $email, EmailVerificationStatus $status): void
    {
        $model::query()->whereKey($key)->where('email', $email)->toBase()->update(['email_verified' => $status->value]);
    }
}
