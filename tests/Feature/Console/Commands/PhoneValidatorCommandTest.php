<?php

declare(strict_types=1);

namespace Tests\Feature\Console\Commands;

use App\Models\Company;
use App\Models\Contact;
use App\Models\Customer;
use App\Models\Lead;
use App\Models\Supplier\SupplierContact;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class PhoneValidatorCommandTest extends TestCase
{
    #[Test]
    public function it_verifies_the_valid_phones_of_customers_and_leads(): void
    {
        $customer = Customer::factory()->create(['country_id' => 'gb', 'phone' => '4407847430288', 'phone_verified' => false, 'mobile' => null, 'phone2' => null]);
        $lead = Lead::factory()->create(['country_id' => 'gb', 'phone' => '447847430288', 'phone_verified' => null, 'mobile' => null, 'phone2' => null]);

        $this->artisan('crm:phone:validate')->assertSuccessful();

        $this->assertTrue((bool) $customer->fresh()->phone_verified);
        $this->assertTrue((bool) $lead->fresh()->phone_verified);
    }

    #[Test]
    public function verifying_a_phone_keeps_the_last_update_date(): void
    {
        $customer = Customer::factory()->create(['country_id' => 'gb', 'phone' => '447847430288', 'phone_verified' => false, 'mobile' => null, 'phone2' => null, 'updated_at' => '2026-01-15 10:00:00']);
        $this->travel(1)->days();

        $this->artisan('crm:phone:validate')->assertSuccessful();

        $this->assertTrue((bool) $customer->fresh()->phone_verified);
        $this->assertSame('2026-01-15 10:00:00', $customer->fresh()->updated_at->format('Y-m-d H:i:s'));
    }

    #[Test]
    public function it_leaves_invalid_phones_unverified(): void
    {
        $customer = Customer::factory()->create(['country_id' => 'gb', 'phone' => '123', 'phone_verified' => false, 'mobile' => null, 'phone2' => null]);

        $this->artisan('crm:phone:validate')->assertSuccessful();

        $this->assertFalse((bool) $customer->fresh()->phone_verified);
    }

    #[Test]
    public function it_verifies_the_valid_phones_of_contacts(): void
    {
        $contact = Contact::factory()->create(['country_id' => 'gb', 'phone' => '447847430288', 'mobile' => '123']);

        $this->artisan('crm:phone:validate')->assertSuccessful();

        $contact->refresh();
        $this->assertTrue((bool) $contact->phone_verified);
        $this->assertFalse((bool) $contact->mobile_verified);
    }

    #[Test]
    public function it_verifies_the_valid_phones_of_supplier_contacts(): void
    {
        $contact = SupplierContact::factory()->create(['country_id' => 'gb', 'phone' => '447847430288', 'mobile' => '123']);

        $this->artisan('crm:phone:validate')->assertSuccessful();

        $contact->refresh();
        $this->assertTrue((bool) $contact->phone_verified);
        $this->assertFalse((bool) $contact->mobile_verified);
    }

    #[Test]
    public function a_record_without_a_country_is_read_with_the_country_of_its_company(): void
    {
        $company = Company::factory()->create(['country_id' => 'gb']);
        $contact = Contact::factory()->create(['company_id' => $company->id, 'country_id' => null, 'phone' => '07847430288', 'mobile' => null]);

        $this->artisan('crm:phone:validate')->assertSuccessful();

        $this->assertTrue((bool) $contact->fresh()->phone_verified);
    }

    #[Test]
    public function a_record_with_an_unknown_country_code_is_read_with_the_country_of_its_company(): void
    {
        $company = Company::factory()->create(['country_id' => 'gb']);
        $contact = Contact::factory()->create(['company_id' => $company->id, 'country_id' => 'zz', 'phone' => '07847430288', 'mobile' => null]);

        $this->artisan('crm:phone:validate')->assertSuccessful();

        $this->assertTrue((bool) $contact->fresh()->phone_verified);
    }

    #[Test]
    public function the_country_of_the_record_comes_before_the_country_of_its_company(): void
    {
        $company = Company::factory()->create(['country_id' => 'es']);
        $contact = Contact::factory()->create(['company_id' => $company->id, 'country_id' => 'gb', 'phone' => '07847430288', 'mobile' => null]);

        $this->artisan('crm:phone:validate')->assertSuccessful();

        $this->assertTrue((bool) $contact->fresh()->phone_verified);
    }

    #[Test]
    public function a_phone_changed_while_the_command_runs_is_not_marked_as_verified(): void
    {
        $contact = Contact::factory()->create(['country_id' => 'gb', 'phone' => '447847430288', 'mobile' => null]);
        Contact::retrieved(function (Contact $retrieved) use ($contact): void {
            Contact::query()->whereKey($contact->id)->toBase()->update(['phone' => '123']);
        });

        $this->artisan('crm:phone:validate')->assertSuccessful();

        $stored = Contact::query()->whereKey($contact->id)->toBase()->first(['phone', 'phone_verified']);
        $this->assertSame('123', $stored->phone);
        $this->assertFalse((bool) $stored->phone_verified);
    }
}
