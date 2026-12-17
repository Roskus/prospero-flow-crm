<?php

declare(strict_types=1);

namespace Tests\Feature\Services;

use App\Services\PdfRenderService;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class PdfRenderServiceTest extends TestCase
{
    private const string TEMPLATE = <<<'BLADE'
        <html><head><meta charset="utf-8"><style>
        body { font-family: DejaVu Sans, sans-serif; }
        @include('pdf.fonts')
        </style></head><body><p>{{ $text }}</p><b>{{ $text }}</b></body></html>
        BLADE;

    #[Test]
    public function it_renders_a_pdf_document(): void
    {
        $pdf = app(PdfRenderService::class)->render('<html><body><p>Total</p></body></html>');

        $this->assertStringStartsWith('%PDF', $pdf);
    }

    #[Test]
    public function japanese_locale_embeds_only_the_used_glyphs_of_noto_sans_jp(): void
    {
        App::setLocale('ja');

        $pdf = app(PdfRenderService::class)->render(Blade::render(self::TEMPLATE, ['text' => '合計 請求書']));

        $this->assertMatchesRegularExpression('/\/BaseFont \/[A-Z]{6}\+NotoSansJP-Regular/', $pdf);
        $this->assertMatchesRegularExpression('/\/BaseFont \/[A-Z]{6}\+NotoSansJP-Bold/', $pdf);
        $this->assertStringNotContainsString('DejaVuSans', $pdf);
        $this->assertLessThan(200_000, strlen($pdf));
    }

    #[Test]
    public function other_locales_keep_dejavu_sans(): void
    {
        App::setLocale('es');

        $html = Blade::render(self::TEMPLATE, ['text' => 'Total']);
        $pdf = app(PdfRenderService::class)->render($html);

        $this->assertStringNotContainsString('Noto Sans JP', $html);
        $this->assertStringContainsString('DejaVuSans', $pdf);
        $this->assertStringNotContainsString('NotoSansJP', $pdf);
    }

    #[Test]
    public function japanese_render_warms_the_font_cache_once_under_a_lock(): void
    {
        $readyFile = storage_path('fonts/'.PdfRenderService::FONT_CACHE_READY_FILE);
        @unlink($readyFile);
        App::setLocale('ja');

        app(PdfRenderService::class)->render(Blade::render(self::TEMPLATE, ['text' => '合計']));

        $this->assertFileExists($readyFile);
        $this->assertFileExists(storage_path('fonts/installed-fonts.json'));
        $this->assertStringContainsString('noto sans jp', (string) file_get_contents(storage_path('fonts/installed-fonts.json')));
        $this->assertTrue(Cache::lock('pdf-cjk-font-cache', 120)->get(), 'The warm-up must release its lock.');
    }

    #[Test]
    public function warm_font_cache_renders_without_taking_the_lock(): void
    {
        App::setLocale('ja');
        app(PdfRenderService::class)->render(Blade::render(self::TEMPLATE, ['text' => '合計']));
        $lock = Cache::lock('pdf-cjk-font-cache', 120);
        $lock->get();

        try {
            $pdf = app(PdfRenderService::class)->render(Blade::render(self::TEMPLATE, ['text' => '注文']));
        } finally {
            $lock->release();
        }

        $this->assertMatchesRegularExpression('/\/BaseFont \/[A-Z]{6}\+NotoSansJP-Regular/', $pdf);
    }

    #[Test]
    public function local_project_files_cannot_be_embedded_as_images(): void
    {
        $pdf = app(PdfRenderService::class)->render('<html><body><img src="'.public_path('favicon.png').'"></body></html>');

        $this->assertStringNotContainsString('/Subtype /Image', $pdf);
    }

    #[Test]
    public function data_uri_images_are_still_embedded(): void
    {
        $png = base64_encode((string) file_get_contents(public_path('favicon.png')));

        $pdf = app(PdfRenderService::class)->render('<html><body><img src="data:image/png;base64,'.$png.'"></body></html>');

        $this->assertStringContainsString('/Subtype /Image', $pdf);
    }

    #[Test]
    public function only_cjk_locales_use_the_cjk_font(): void
    {
        $this->assertTrue(PdfRenderService::usesCjkFont('ja'));
        $this->assertFalse(PdfRenderService::usesCjkFont('en'));
        $this->assertFalse(PdfRenderService::usesCjkFont('es'));
    }

    #[Test]
    public function bundled_fonts_ship_with_their_license(): void
    {
        $this->assertFileExists(resource_path('fonts/NotoSansJP-Regular.ttf'));
        $this->assertFileExists(resource_path('fonts/NotoSansJP-Bold.ttf'));
        $this->assertFileExists(resource_path('fonts/OFL.txt'));
    }
}
