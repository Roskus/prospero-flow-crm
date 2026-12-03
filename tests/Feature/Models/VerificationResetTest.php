<?php

declare(strict_types=1);

namespace Tests\Feature\Models;

use App\Enums\EmailVerificationStatus;
use App\Models\Contact;
use App\Models\Customer;
use App\Models\Lead;
use App\Models\Prospect;
use App\Models\Supplier\SupplierContact;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class VerificationResetTest extends TestCase
{
    /**
     * @return array<string, array{class-string<Prospect>}>
     */
    public static function prospects(): array
    {
        return [
            'customer' => [Customer::class],
            'lead' => [Lead::class],
        ];
    }

    #[Test]
    #[DataProvider('prospects')]
    public function changing_the_email_sends_it_back_to_validation(string $class): void
    {
        $prospect = $this->verifiedProspect($class);

        $prospect->update(['email' => 'new@example.com']);

        $prospect->refresh();
        $this->assertSame(EmailVerificationStatus::Pending, $prospect->email_verified);
        $this->assertTrue((bool) $prospect->phone_verified);
    }

    #[Test]
    #[DataProvider('prospects')]
    public function changing_a_phone_only_unverifies_that_phone(string $class): void
    {
        $prospect = $this->verifiedProspect($class);

        $prospect->update(['mobile' => '+34600000002']);

        $prospect->refresh();
        $this->assertFalse((bool) $prospect->mobile_verified);
        $this->assertTrue((bool) $prospect->phone_verified);
        $this->assertTrue((bool) $prospect->phone2_verified);
        $this->assertSame(EmailVerificationStatus::Valid, $prospect->email_verified);
    }

    #[Test]
    #[DataProvider('prospects')]
    public function other_changes_and_reformatted_numbers_keep_the_verification(string $class): void
    {
        $prospect = $this->verifiedProspect($class);

        $prospect->update(['name' => 'Renamed', 'phone' => '+34 600 000 000', 'email' => 'verified@example.com']);

        $prospect->refresh();
        $this->assertTrue((bool) $prospect->phone_verified);
        $this->assertSame(EmailVerificationStatus::Valid, $prospect->email_verified);
    }

    #[Test]
    #[DataProvider('prospects')]
    public function changing_the_website_sends_it_back_to_the_website_checker(string $class): void
    {
        $prospect = $this->verifiedProspect($class);

        $prospect->update(['website' => 'https://other.example.com']);

        $prospect->refresh();
        $this->assertNull($prospect->website_verified);
        $this->assertTrue((bool) $prospect->phone_verified);
        $this->assertSame(EmailVerificationStatus::Valid, $prospect->email_verified);
    }

    #[Test]
    #[DataProvider('prospects')]
    public function a_website_with_only_a_new_trailing_slash_keeps_the_verification(string $class): void
    {
        $prospect = $this->verifiedProspect($class);

        $prospect->update(['website' => 'https://verified.example.com/']);

        $this->assertTrue((bool) $prospect->refresh()->website_verified);
    }

    #[Test]
    public function changing_the_email_or_a_phone_of_a_contact_sends_it_back_to_validation(): void
    {
        $contact = $this->verifiedContact();

        $contact->email = 'new@example.com';
        $contact->mobile = '600000002';
        $contact->save();

        $contact->refresh();
        $this->assertSame(EmailVerificationStatus::Pending, $contact->email_verified);
        $this->assertFalse((bool) $contact->mobile_verified);
        $this->assertTrue((bool) $contact->phone_verified);
    }

    #[Test]
    public function other_changes_of_a_contact_keep_the_verification(): void
    {
        $contact = $this->verifiedContact();

        $contact->update(['first_name' => 'Renamed', 'email' => 'verified@example.com']);

        $contact->refresh();
        $this->assertSame(EmailVerificationStatus::Valid, $contact->email_verified);
        $this->assertTrue((bool) $contact->phone_verified);
        $this->assertTrue((bool) $contact->mobile_verified);
    }

    #[Test]
    public function changing_the_email_or_a_phone_of_a_supplier_contact_sends_it_back_to_validation(): void
    {
        $contact = SupplierContact::factory()->create(['company_id' => $this->user->company_id, 'email' => 'verified@example.com', 'phone' => '600000000', 'mobile' => '600000001']);
        $contact->forceFill(['email_verified' => EmailVerificationStatus::Valid, 'phone_verified' => true, 'mobile_verified' => true])->saveQuietly();

        $contact->email = 'verified@example.com';
        $contact->first_name = 'Renamed';
        $contact->save();
        $contact->refresh();
        $this->assertSame(EmailVerificationStatus::Valid, $contact->email_verified);
        $this->assertTrue((bool) $contact->phone_verified);

        $contact->email = 'new@example.com';
        $contact->phone = '600000002';
        $contact->save();
        $contact->refresh();
        $this->assertSame(EmailVerificationStatus::Pending, $contact->email_verified);
        $this->assertFalse((bool) $contact->phone_verified);
        $this->assertTrue((bool) $contact->mobile_verified);
    }

    private function verifiedContact(): Contact
    {
        $contact = Contact::factory()->create([
            'company_id' => $this->user->company_id,
            'email' => 'verified@example.com',
            'phone' => '600000000',
            'mobile' => '600000001',
        ]);

        $contact->forceFill([
            'email_verified' => EmailVerificationStatus::Valid,
            'phone_verified' => true,
            'mobile_verified' => true,
        ])->saveQuietly();

        return $contact->refresh();
    }

    /**
     * @param  class-string<Prospect>  $class
     */
    private function verifiedProspect(string $class): Prospect
    {
        $prospect = $class::factory()->create([
            'company_id' => $this->user->company_id,
            'seller_id' => $this->user->id,
            'email' => 'verified@example.com',
            'phone' => '+34600000000',
            'phone2' => '+34600000001',
            'mobile' => '+34600000003',
            'website' => 'https://verified.example.com',
        ]);

        $prospect->forceFill([
            'email_verified' => EmailVerificationStatus::Valid,
            'phone_verified' => true,
            'phone2_verified' => true,
            'mobile_verified' => true,
            'website_verified' => true,
        ])->saveQuietly();

        return $prospect->refresh();
    }
}
