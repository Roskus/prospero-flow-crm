<?php

declare(strict_types=1);

namespace Tests\Feature\Translations;

use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Finder\SplFileInfo;
use Tests\TestCase;

class LocaleCatalogTest extends TestCase
{
    /**
     * @return array<string, array{string}>
     */
    public static function catalogs(): array
    {
        return collect(glob(dirname(__DIR__, 3).'/lang/*.json'))
            ->mapWithKeys(fn (string $path): array => [basename($path, '.json') => [basename($path, '.json')]])
            ->all();
    }

    #[Test]
    public function every_selectable_locale_has_a_catalog(): void
    {
        foreach (array_keys(config('app.locales')) as $locale) {
            $this->assertFileExists(lang_path($locale.'.json'), "The {$locale} locale has no catalog");
        }
    }

    #[Test]
    public function japanese_is_selectable(): void
    {
        $this->assertSame('Japanese', config('app.locales.ja'));
    }

    #[Test]
    #[DataProvider('catalogs')]
    public function catalog_translates_every_english_key(string $locale): void
    {
        $missingKeys = array_keys(array_diff_key($this->catalog('en'), $this->catalog($locale)));

        $this->assertSame([], $missingKeys, "Missing {$locale} translations");
    }

    #[Test]
    #[DataProvider('catalogs')]
    public function catalog_keys_are_sorted_alphabetically(string $locale): void
    {
        $keys = array_keys($this->catalog($locale));
        $sortedKeys = $keys;
        usort($sortedKeys, fn (string $a, string $b): int => strcasecmp($a, $b) ?: strcmp($a, $b));

        $this->assertSame($sortedKeys, $keys, "lang/{$locale}.json keys are not sorted case-insensitively");
    }

    /**
     * Translations may contain apostrophes (l'ordine, l'utilisateur), which end a quoted JavaScript string.
     */
    #[Test]
    public function views_pass_translations_to_javascript_through_the_js_directive(): void
    {
        $offendingLines = collect(File::allFiles(resource_path('views')))
            ->flatMap(function (SplFileInfo $file): array {
                $lines = preg_grep('/\'\{\{\s*__\(|`[^`]*\{\{\s*__\(/', explode("\n", $file->getContents()));

                return array_map(fn (string $line): string => $file->getRelativePathname().': '.trim($line), $lines);
            })
            ->values()
            ->all();

        $this->assertSame([], $offendingLines);
    }

    #[Test]
    public function every_key_used_in_the_code_is_in_the_english_catalog(): void
    {
        $files = [
            ...File::allFiles(app_path()),
            ...File::allFiles(resource_path('views')),
        ];

        $keys = collect($files)
            ->flatMap(function (SplFileInfo $file): array {
                preg_match_all('/(?:__|@lang|trans)\(\s*([\'"])((?:(?!\1)[^\\\\]|\\\\.)*)\1\s*[,)]/', $file->getContents(), $matches);

                return array_map(stripslashes(...), $matches[2]);
            })
            ->reject(fn (string $key): bool => $this->isGroupKey($key))
            ->unique()
            ->values();

        $this->assertNotEmpty($keys);

        $missingKeys = $keys->reject(fn (string $key): bool => array_key_exists($key, $this->catalog('en')))->values()->all();

        $this->assertSame([], $missingKeys);
    }

    #[Test]
    #[DataProvider('catalogs')]
    public function catalog_keeps_the_placeholders_and_has_no_empty_values(string $locale): void
    {
        foreach ($this->catalog($locale) as $key => $translation) {
            $this->assertNotSame('', trim((string) $translation), "{$locale}: \"{$key}\" is empty");
            $this->assertSame($this->placeholders($key), $this->placeholders((string) $translation), "{$locale}: \"{$key}\" changes its placeholders");
        }
    }

    #[Test]
    public function date_range_labels_do_not_reuse_the_email_sender_and_recipient_keys(): void
    {
        $views = [
            'report/sale.blade.php',
            'report/sale_pdf.blade.php',
            'report/hours.blade.php',
            'transaction/index.blade.php',
            'rrhh/time_off/index.blade.php',
            'rrhh/time_off_approval/index.blade.php',
        ];

        foreach ($views as $view) {
            $contents = File::get(resource_path('views/'.$view));

            $this->assertStringContainsString("__('Start date')", $contents, $view);
            $this->assertStringContainsString("__('End date')", $contents, $view);
            $this->assertStringNotContainsString("__('From')", $contents, $view);
            $this->assertStringNotContainsString("__('To')", $contents, $view);
        }
    }

    #[Test]
    public function japanese_tells_email_senders_apart_from_start_dates(): void
    {
        $japanese = $this->catalog('ja');

        $this->assertSame('送信元', $japanese['From']);
        $this->assertSame('宛先', $japanese['To']);
        $this->assertSame('開始日', $japanese['Start date']);
        $this->assertSame('終了日', $japanese['End date']);
    }

    /**
     * @return array<string, string>
     */
    private function catalog(string $locale): array
    {
        return json_decode(File::get(lang_path($locale.'.json')), true, flags: JSON_THROW_ON_ERROR);
    }

    /**
     * Keys such as "calendar.Monday" or "package::file.key" live in PHP translation files, not in the JSON catalogs.
     */
    private function isGroupKey(string $key): bool
    {
        if (str_contains($key, '::')) {
            return true;
        }

        return preg_match('/^([\w-]+)\.[\w.-]+$/', $key, $matches) === 1
            && is_file(lang_path('en/'.$matches[1].'.php'));
    }

    /**
     * @return list<string>
     */
    private function placeholders(string $text): array
    {
        preg_match_all('/:[a-zA-Z_]+/', $text, $matches);
        $placeholders = $matches[0];
        sort($placeholders);

        return $placeholders;
    }
}
