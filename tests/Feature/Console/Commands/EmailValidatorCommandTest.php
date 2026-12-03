<?php

declare(strict_types=1);

namespace Tests\Feature\Console\Commands;

use App\Enums\EmailVerificationStatus;
use App\Models\Supplier\SupplierContact;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class EmailValidatorCommandTest extends TestCase
{
    #[Test]
    public function it_marks_invalid_supplier_contact_emails(): void
    {
        $supplierContact = SupplierContact::factory()->create([
            'email' => 'ld.@example.com',
            'email_verified' => EmailVerificationStatus::Pending,
        ]);

        $this->artisan('crm:email:validate')->assertSuccessful();

        $this->assertSame(EmailVerificationStatus::Invalid, $supplierContact->fresh()->email_verified);
    }

    #[Test]
    public function it_skips_already_verified_supplier_contact_emails(): void
    {
        $supplierContact = SupplierContact::factory()->create([
            'email' => 'ld.@example.com',
            'email_verified' => EmailVerificationStatus::Valid,
        ]);

        $this->artisan('crm:email:validate')->assertSuccessful();

        $this->assertSame(EmailVerificationStatus::Valid, $supplierContact->fresh()->email_verified);
    }

    #[Test]
    public function an_email_changed_while_the_command_runs_keeps_waiting_for_validation(): void
    {
        $supplierContact = SupplierContact::factory()->create([
            'email' => 'ld.@example.com',
            'email_verified' => EmailVerificationStatus::Pending,
        ]);
        SupplierContact::retrieved(function (SupplierContact $retrieved) use ($supplierContact): void {
            SupplierContact::query()->whereKey($supplierContact->id)->toBase()->update(['email' => 'new@example.com']);
        });

        $this->artisan('crm:email:validate')->assertSuccessful();

        $stored = SupplierContact::query()->whereKey($supplierContact->id)->toBase()->first(['email', 'email_verified']);
        $this->assertSame('new@example.com', $stored->email);
        $this->assertSame(EmailVerificationStatus::Pending->value, (int) $stored->email_verified);
    }

    #[Test]
    public function validating_an_email_keeps_the_last_update_date(): void
    {
        $supplierContact = SupplierContact::factory()->create([
            'email' => 'ld.@example.com',
            'email_verified' => EmailVerificationStatus::Pending,
            'updated_at' => '2026-01-15 10:00:00',
        ]);
        $this->travel(1)->days();

        $this->artisan('crm:email:validate')->assertSuccessful();

        $supplierContact->refresh();
        $this->assertSame(EmailVerificationStatus::Invalid, $supplierContact->email_verified);
        $this->assertSame('2026-01-15', $supplierContact->updated_at->format('Y-m-d'));
    }
}
