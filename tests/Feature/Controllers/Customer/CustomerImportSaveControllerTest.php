<?php

declare(strict_types=1);

namespace Tests\Feature\Controllers\Customer;

use App\Models\Customer;
use Illuminate\Http\UploadedFile;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class CustomerImportSaveControllerTest extends TestCase
{
    #[Test]
    public function it_can_import_customers_from_csv()
    {
        $response = $this->post('customer/import/save', []);
        $response->assertRedirect();
        $response->assertSessionHasErrors();

        $fileName = 'pflow_customer_example_20230414.csv';
        $sourcePath = public_path('asset/upload/example/'.$fileName);
        $uploadDir = storage_path('uploads');

        if (! is_dir($uploadDir)) {
            mkdir($uploadDir, 0755, true);
        }
        copy($sourcePath, $uploadDir.'/'.$fileName);

        $file = new UploadedFile($uploadDir.'/'.$fileName, $fileName, 'text/csv', null, true);
        $response = $this->post('customer/import/save', ['upload' => $file]);
        $response->assertRedirect('/customer');

        $customer = Customer::first();
        $this->assertEquals('11111122233', $customer->external_id);
        $this->assertEquals('John Doe', $customer->name);
        $this->assertEquals('John Doe Corp.', $customer->business_name);
        $this->assertEquals('1111111111', $customer->phone);
    }

    #[Test]
    public function it_normalizes_the_imported_values(): void
    {
        $csv = "name;phone;email2;country_id;website;tags;dob;industry_id;company_id\n"
            ."Full Corp;(555) 123-4567;second@example.com; ES ;https://example.com/;one, ,two,;1990-02-20;;999999\n"
            ."Bare Corp;;;Spain;;;;;\n"
            .";555;;;;;;;\n";

        $response = $this->post('customer/import/save', ['upload' => UploadedFile::fake()->createWithContent('customers.csv', $csv)]);

        $response->assertRedirect('/customer');
        $response->assertSessionHas('count', 2);

        $full = Customer::where('name', 'Full Corp')->firstOrFail();
        $this->assertSame('5551234567', $full->phone);
        $this->assertSame('second@example.com', $full->email2);
        $this->assertSame('es', $full->country_id);
        $this->assertSame('https://example.com', $full->website);
        $this->assertSame(['one', 'two'], $full->tags);
        $this->assertStringStartsWith('1990-02-20', (string) $full->dob);
        $this->assertSame(auth()->user()->company_id, $full->company_id);
        $this->assertSame(auth()->id(), $full->seller_id);

        $bare = Customer::where('name', 'Bare Corp')->firstOrFail();
        $this->assertNull($bare->email2);
        $this->assertNull($bare->dob);
        $this->assertNull($bare->industry_id);
        $this->assertNull($bare->tags);
    }

    #[Test]
    public function it_keeps_the_line_breaks_of_the_imported_notes(): void
    {
        $csv = "name;country_id;notes\nNoted Corp;es;\"first\nsecond\"\n";

        $this->post('customer/import/save', ['upload' => UploadedFile::fake()->createWithContent('customers.csv', $csv)])
            ->assertRedirect('/customer');

        $this->assertSame("first\nsecond", Customer::where('name', 'Noted Corp')->firstOrFail()->notes);
    }

    #[Test]
    public function a_value_that_is_not_valid_is_discarded_and_reported_with_its_row_and_column(): void
    {
        $csv = "name;country_id;dob\nFirst Corp;es;1990-02-20\nBroken Date Corp;es;not-a-date\nLast Corp;es;1985-07-01\n";

        $response = $this->post('customer/import/save', ['upload' => UploadedFile::fake()->createWithContent('customers.csv', $csv)]);

        $response->assertRedirect('/customer');
        $response->assertSessionHas('status', 'warning');
        $response->assertSessionHas('count', 3);
        $response->assertSessionHas('import_issues', [__('Row :row: the value of the :column column is not valid and was discarded.', ['row' => 3, 'column' => 'dob'])]);
        $this->assertNull(Customer::where('name', 'Broken Date Corp')->firstOrFail()->dob);
        $this->assertStringStartsWith('1985-07-01', (string) Customer::where('name', 'Last Corp')->firstOrFail()->dob);
    }

    #[Test]
    public function a_row_that_cannot_be_saved_is_reported_and_the_next_rows_are_still_imported(): void
    {
        $csv = "name;country_id;vat\nFirst Corp;es;\nToo Long Corp;es;".str_repeat('9', 300)."\n\nLast Corp;es;\n";

        $response = $this->post('customer/import/save', ['upload' => UploadedFile::fake()->createWithContent('customers.csv', $csv)]);

        $response->assertRedirect('/customer');
        $response->assertSessionHas('count', 2);
        $issues = session('import_issues');
        $this->assertCount(1, $issues);
        $this->assertStringStartsWith(__('Row :row was not imported: :message', ['row' => 3, 'message' => '']), $issues[0]);
        $this->assertFalse(Customer::where('name', 'Too Long Corp')->exists());
        $this->assertTrue(Customer::where('name', 'Last Corp')->exists());
    }

    #[Test]
    public function the_problems_of_the_import_are_listed_on_the_page(): void
    {
        $this->withSession(['import_issues' => ['Row 3: the value of the dob column is not valid and was discarded.']])
            ->get('/customer')
            ->assertOk()
            ->assertSeeText(__('Rows with problems'))
            ->assertSeeText('Row 3: the value of the dob column is not valid and was discarded.');
    }
}
