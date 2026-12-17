<?php

declare(strict_types=1);

namespace Tests\Feature\Services;

use App\Services\PdfRenderService;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Blade;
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
