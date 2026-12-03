<?php

declare(strict_types=1);

namespace Tests\Feature\Views;

use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class LayoutAssetIntegrityTest extends TestCase
{
    /**
     * Google Fonts serves a different stylesheet per browser, so it cannot carry a fixed integrity hash.
     */
    private const string UNHASHABLE_HOST = 'https://fonts.googleapis.com/';

    /**
     * @return array<string, array{string}>
     */
    public static function layouts(): array
    {
        return [
            'app' => ['layouts/app.blade.php'],
            'basic' => ['layouts/basic.blade.php'],
            'print' => ['layouts/print.blade.php'],
            'html editor' => ['components/html_editor.blade.php'],
            'tom select' => ['components/tom_select.blade.php'],
        ];
    }

    #[Test]
    public function no_view_loads_the_commercial_ckeditor_cdn(): void
    {
        $views = collect(File::allFiles(resource_path('views')))
            ->filter(fn ($file): bool => str_contains($file->getContents(), 'cdn.ckeditor.com'))
            ->map(fn ($file): string => $file->getRelativePathname())
            ->values()
            ->all();

        $this->assertSame([], $views);
    }

    #[Test]
    public function every_view_loads_the_same_bootstrap_version(): void
    {
        $versions = collect(File::allFiles(resource_path('views')))
            ->flatMap(function ($file): array {
                preg_match_all('#cdn\.jsdelivr\.net/npm/bootstrap@([^/"]+)/#', $file->getContents(), $matches);

                return $matches[1];
            })
            ->unique()
            ->values()
            ->all();

        $this->assertSame(['5.3.9'], $versions);
    }

    #[Test]
    #[DataProvider('layouts')]
    public function every_external_script_and_stylesheet_has_an_integrity_check(string $layout): void
    {
        $source = (string) preg_replace('/<!--.*?-->/s', '', File::get(resource_path('views/'.$layout)));
        preg_match_all('/<(?:script|link)\b((?:[^>"\']|"[^"]*"|\'[^\']*\')*)>/', $source, $tags, PREG_SET_ORDER);

        $violations = [];

        foreach ($tags as [$tag, $attributes]) {
            if (preg_match('/\b(?:src|href)="(https:\/\/[^"]+)"/', $attributes, $url) !== 1 || str_starts_with($url[1], self::UNHASHABLE_HOST)) {
                continue;
            }

            if (preg_match('/\bintegrity="sha(?:256|384|512)-[^"]+"/', $attributes) !== 1 || ! str_contains($attributes, 'crossorigin="anonymous"')) {
                $violations[] = $url[1];
            }
        }

        $this->assertSame([], $violations);
    }
}
