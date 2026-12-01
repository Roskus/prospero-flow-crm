<?php

declare(strict_types=1);

namespace Tests\Feature\Controllers\Lead;

use App\Models\Lead;
use Illuminate\Http\UploadedFile;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class LeadImportSaveControllerTest extends TestCase
{
    #[Test]
    public function it_can_import_leads_from_csv()
    {
        $response = $this->post('lead/import/save', []);
        $response->assertRedirect();
        $response->assertSessionHasErrors();

        $baseName = 'lead_example';
        $sourcePath = base_path("tests/Feature/Controllers/Lead/{$baseName}.csv");

        // The controller reads from getPath()/{name_without_extension}, copy there
        $tempDir = sys_get_temp_dir();
        copy($sourcePath, "{$tempDir}/{$baseName}.csv");
        copy($sourcePath, "{$tempDir}/{$baseName}");

        $file = new UploadedFile("{$tempDir}/{$baseName}.csv", "{$baseName}.csv", 'text/csv', null, true);
        $response = $this->post('lead/import/save', ['upload' => $file]);
        $response->assertRedirect('/lead');
        $response->assertSessionHasNoErrors();

        $lead = Lead::first();
        $this->assertNotNull($lead);
        $this->assertEquals('John Doe Corp.', $lead->name);
        $this->assertEquals('John Doe Corp.', $lead->business_name);
        $this->assertEquals('1111111111', $lead->phone);
        $this->assertSame('us', $lead->country_id);
    }

    #[Test]
    public function it_normalizes_the_imported_values(): void
    {
        $csv = "name;phone;email2;country_id;website;tags;dob;industry_id;company_id\n"
            ."Full Corp;(555) 123-4567;second@example.com; ES ;https://example.com/;one, two;1990-02-20;;999999\n"
            ."Bare Corp;;;Spain;;;;;\n"
            .";555;;;;;;;\n";

        $response = $this->post('lead/import/save', ['upload' => UploadedFile::fake()->createWithContent('leads.csv', $csv)]);

        $response->assertRedirect('/lead');
        $response->assertSessionHas('count', 2);

        $full = Lead::where('name', 'Full Corp')->firstOrFail();
        $this->assertSame('5551234567', $full->phone);
        $this->assertSame('second@example.com', $full->email2);
        $this->assertSame('es', $full->country_id);
        $this->assertSame('https://example.com', $full->website);
        $this->assertSame(['one', 'two'], $full->tags);
        $this->assertStringStartsWith('1990-02-20', (string) $full->dob);
        $this->assertSame(auth()->user()->company_id, $full->company_id);
        $this->assertSame(auth()->id(), $full->seller_id);

        $bare = Lead::where('name', 'Bare Corp')->firstOrFail();
        $this->assertNull($bare->email2);
        $this->assertNull($bare->dob);
        $this->assertNull($bare->industry_id);
        $this->assertSame([''], $bare->tags);
    }
}
