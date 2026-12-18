<?php

declare(strict_types=1);

namespace Tests\Feature\Controllers;

use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ManifestControllerTest extends TestCase
{
    #[Test]
    public function manifest_reads_the_app_name_and_description_from_config(): void
    {
        config([
            'app.name' => 'Acme CRM',
            'app.short_name' => 'Acme',
            'app.description' => 'Sales from the cloud',
        ]);

        $response = $this->get(route('manifest'));

        $response->assertOk();
        $response->assertJson([
            'lang' => 'en',
            'name' => 'Acme CRM',
            'short_name' => 'Acme',
            'description' => 'Sales from the cloud',
        ]);
    }
}
