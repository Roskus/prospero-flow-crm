<?php

declare(strict_types=1);

namespace Tests\Feature\Views;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class HtmlEditorTest extends TestCase
{
    /**
     * @return array<string, array{string, string}>
     */
    public static function translatedLocales(): array
    {
        return [
            'spanish' => ['es', 'es'],
            'spanish (Mexico)' => ['es-MX', 'es'],
            'spanish (Spain)' => ['es-ES', 'es'],
            'french' => ['fr', 'fr'],
            'italian' => ['it', 'it'],
            'portuguese' => ['pt', 'pt'],
            'german' => ['de', 'de'],
        ];
    }

    #[Test]
    #[DataProvider('translatedLocales')]
    public function the_editor_loads_only_the_translation_of_the_app_locale(string $locale, string $editorLanguage): void
    {
        $html = $this->renderEditor($locale);

        $this->assertSame(1, substr_count($html, '/dist/translations/'));
        $this->assertStringContainsString('/dist/translations/'.$editorLanguage.'.umd.js', $html);
        $this->assertMatchesRegularExpression('/translations\/'.$editorLanguage.'\.umd\.js" integrity="sha384-[A-Za-z0-9+\/]{64}"/', $html);
        $this->assertStringContainsString("language: '".$editorLanguage."'", $html);
        $this->assertStringContainsString('translations: [CKEDITOR_TRANSLATIONS]', $html);
    }

    #[Test]
    public function the_english_editor_loads_no_translation(): void
    {
        $html = $this->renderEditor('en');

        $this->assertStringNotContainsString('/dist/translations/', $html);
        $this->assertStringNotContainsString('CKEDITOR_TRANSLATIONS', $html);
        $this->assertStringContainsString("language: 'en'", $html);
    }

    #[Test]
    public function the_simple_editor_does_not_load_raw_html_plugins(): void
    {
        $this->assertStringContainsString('const isSimpleEditor = true;', $this->renderEditor('en', 'simple'));
        $this->assertStringContainsString('const isSimpleEditor = false;', $this->renderEditor('en'));
        $this->assertStringContainsString('const isSimpleEditor = false;', $this->renderEditor('en', 'advanced'));
    }

    #[Test]
    public function embedded_html_is_never_previewed(): void
    {
        $html = $this->renderEditor('en');

        $this->assertStringContainsString('showPreviews: false', $html);
        $this->assertStringNotContainsString('showPreviews: true', $html);
    }

    private function renderEditor(string $locale, ?string $editorType = null): string
    {
        app()->setLocale($locale);

        return view('components.html_editor', [
            'id' => 'body',
            'placeholder' => 'Description',
            'editorType' => $editorType,
        ])->render();
    }
}
