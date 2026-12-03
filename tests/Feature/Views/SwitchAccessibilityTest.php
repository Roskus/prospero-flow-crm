<?php

declare(strict_types=1);

namespace Tests\Feature\Views;

use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class SwitchAccessibilityTest extends TestCase
{
    /**
     * A role attribute set to switch, with any spacing around the equals sign and a quoted or unquoted value.
     */
    private const string SWITCH_ROLE = '/\brole\s*=\s*(["\']?)switch\1(?=[\s\/>]|$)/i';

    /**
     * @return array<string, array{string, bool}>
     */
    public static function roleAttributes(): array
    {
        return [
            'double quotes' => ['<input type="checkbox" role="switch">', true],
            'single quotes' => ["<input type='checkbox' role='switch'>", true],
            'spaces around the equals sign' => ['<input type="checkbox" role = "switch">', true],
            'unquoted' => ['<input type=checkbox role=switch>', true],
            'uppercase' => ['<input type="checkbox" ROLE="SWITCH">', true],
            'another role' => ['<a href="#" role="button">', false],
            'a longer role name' => ['<div role="switcher">', false],
        ];
    }

    #[Test]
    #[DataProvider('roleAttributes')]
    public function the_scan_detects_every_way_of_writing_the_switch_role(string $html, bool $isSwitchRole): void
    {
        $this->assertSame($isSwitchRole, preg_match(self::SWITCH_ROLE, $html) === 1);
    }

    /**
     * A native checkbox exposes its checked state natively and must not carry aria-checked, but Sonar requires
     * aria-checked whenever role="switch" is present, so checkboxes keep their native role.
     */
    #[Test]
    public function no_view_gives_a_checkbox_the_switch_role(): void
    {
        $views = collect(File::allFiles(resource_path('views')))
            ->filter(fn ($file): bool => preg_match(self::SWITCH_ROLE, $file->getContents()) === 1)
            ->map(fn ($file): string => $file->getRelativePathname())
            ->values()
            ->all();

        $this->assertSame([], $views);
    }
}
