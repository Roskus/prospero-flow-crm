<?php

declare(strict_types=1);

namespace Tests\Feature\Controllers\Rrhh\Holiday;

use App\Models\Company;
use App\Models\CompanyHoliday;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class HolidayIndexControllerTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function the_row_actions_are_buttons_and_not_anchors(): void
    {
        $holiday = $this->createHoliday($this->user->company_id, "Saint O'Brien");

        $html = $this->get('/rrhh/holidays?year='.now()->year)->assertOk()->getContent();

        $this->assertStringContainsString('data-id="'.$holiday->id.'"', $html);
        $this->assertStringContainsString('data-name="Saint O&#039;Brien"', $html);
        $this->assertMatchesRegularExpression('#<form action="[^"]*/rrhh/holidays/delete/'.$holiday->id.'" method="POST"#', $html);
        $this->assertStringContainsString('name="_method" value="DELETE"', $html);
        $this->assertStringContainsString('<button type="button"', $this->tableBody($html));
        $this->assertStringNotContainsString('<a', $this->tableBody($html));
    }

    #[Test]
    public function a_holiday_is_deleted_through_the_delete_route(): void
    {
        $holiday = $this->createHoliday($this->user->company_id, 'Founders day');

        $this->delete('/rrhh/holidays/delete/'.$holiday->id)->assertRedirect('/rrhh/holidays');

        $this->assertModelMissing($holiday);
    }

    #[Test]
    public function a_holiday_of_another_company_cannot_be_deleted(): void
    {
        $holiday = $this->createHoliday(Company::factory()->create()->id, 'Foreign day');

        $this->delete('/rrhh/holidays/delete/'.$holiday->id)->assertNotFound();

        $this->assertModelExists($holiday);
    }

    private function tableBody(string $html): string
    {
        preg_match('#<tbody>(.*?)</tbody>#s', $html, $body);

        return $body[1] ?? '';
    }

    private function createHoliday(int $companyId, string $name): CompanyHoliday
    {
        return CompanyHoliday::create([
            'company_id' => $companyId,
            'date' => now()->startOfYear()->addDays(10),
            'name' => $name,
        ]);
    }
}
