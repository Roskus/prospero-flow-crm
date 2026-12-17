<?php

declare(strict_types=1);

namespace Tests\Feature\Translations;

use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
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
    public function japanese_catalog_translates_every_english_key(): void
    {
        $missingKeys = array_keys(array_diff_key($this->catalog('en'), $this->catalog('ja')));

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
