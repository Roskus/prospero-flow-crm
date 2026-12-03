<?php

declare(strict_types=1);

namespace Tests\Feature\Views;

use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class SwitchAccessibilityTest extends TestCase
{
    /**
     * A native checkbox already exposes its checked state, so role="switch" would demand an aria-checked that goes stale on toggle.
     */
    #[Test]
    public function no_view_gives_a_checkbox_the_switch_role(): void
    {
        $views = collect(File::allFiles(resource_path('views')))
            ->filter(fn ($file): bool => preg_match('/role=["\']switch["\']/', $file->getContents()) === 1)
            ->map(fn ($file): string => $file->getRelativePathname())
            ->values()
            ->all();

        $this->assertSame([], $views);
    }
}
