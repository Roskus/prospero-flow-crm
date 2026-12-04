<?php

declare(strict_types=1);

namespace Tests\Feature\Models;

use App\Models\Customer;
use App\Models\Lead;
use App\Models\Prospect;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ProspectMutatorTest extends TestCase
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
    public function phone_numbers_keep_only_digits_and_the_plus_sign(string $class): void
    {
        $prospect = new $class(['phone' => '+34 (645) 12-34.56', 'phone2' => '555/123|4', 'mobile' => null]);

        $this->assertSame('+34645123456', $prospect->phone);
        $this->assertSame('5551234', $prospect->phone2);
        $this->assertNull($prospect->mobile);
    }

    #[Test]
    #[DataProvider('prospects')]
    public function the_website_drops_the_trailing_slash(string $class): void
    {
        $this->assertSame('https://example.com', (new $class(['website' => 'https://example.com/']))->website);
        $this->assertNull((new $class(['website' => null]))->website);
    }

    #[Test]
    #[DataProvider('prospects')]
    public function the_country_keeps_only_a_lowercase_two_letter_code(string $class): void
    {
        $this->assertSame('es', (new $class(['country_id' => ' ES ']))->getAttributes()['country_id']);
        $this->assertSame('', (new $class(['country_id' => 'Spain']))->getAttributes()['country_id']);
        $this->assertNull((new $class(['country_id' => null]))->getAttributes()['country_id']);
    }

    #[Test]
    #[DataProvider('prospects')]
    public function tags_are_trimmed_and_empty_ones_dropped(string $class): void
    {
        $this->assertSame(['one', 'two'], (new $class(['tags' => 'one, ,two,']))->tags);
        $this->assertSame(['three'], (new $class(['tags' => [' three ', '']]))->tags);
        $this->assertNull((new $class(['tags' => ' , ']))->tags);
        $this->assertNull((new $class(['tags' => null]))->tags);
    }

    #[Test]
    #[DataProvider('prospects')]
    public function empty_optional_values_are_stored_as_null(string $class): void
    {
        $prospect = new $class(['email2' => '', 'industry_id' => '', 'dob' => '', 'schedule_contact' => '']);

        $this->assertNull($prospect->email2);
        $this->assertNull($prospect->industry_id);
        $this->assertNull($prospect->dob);
        $this->assertNull($prospect->schedule_contact);
    }

    #[Test]
    #[DataProvider('prospects')]
    public function dates_are_still_stored_as_dates(string $class): void
    {
        $prospect = new $class(['dob' => '1990-02-20', 'schedule_contact' => Carbon::parse('2026-12-03 10:30')]);

        $this->assertSame('1990-02-20', $prospect->dob->format('Y-m-d'));
        $this->assertSame('2026-12-03 10:30', $prospect->schedule_contact->format('Y-m-d H:i'));
    }

    #[Test]
    #[DataProvider('prospects')]
    public function notes_keep_their_line_breaks(string $class): void
    {
        $this->assertSame("first\nsecond", (new $class(['notes' => "first\nsecond"]))->notes);
    }
}
