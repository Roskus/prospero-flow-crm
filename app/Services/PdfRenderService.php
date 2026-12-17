<?php

declare(strict_types=1);

namespace App\Services;

use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Support\Facades\Cache;

class PdfRenderService
{
    /**
     * Locales whose glyphs DejaVu Sans lacks and that render with the bundled Noto Sans JP font instead.
     */
    public const array CJK_LOCALES = ['ja'];

    /**
     * Written once the CJK font metrics are fully cached, so later renders never build them concurrently.
     */
    public const string FONT_CACHE_READY_FILE = '.cjk-fonts-ready';

    private const string FONT_CACHE_LOCK = 'pdf-cjk-font-cache';

    public function render(string $html, string $paper = 'A4', string $orientation = 'portrait'): string
    {
        $readyFile = storage_path('fonts/'.self::FONT_CACHE_READY_FILE);

        if (! self::usesCjkFont() || is_file($readyFile)) {
            return $this->renderWithDompdf($html, $paper, $orientation);
        }

        return $this->renderBuildingCjkFontCache($html, $paper, $orientation, $readyFile);
    }

    public static function usesCjkFont(?string $locale = null): bool
    {
        return in_array($locale ?? app()->getLocale(), self::CJK_LOCALES, true);
    }

    /**
     * Registers the CJK fonts under a lock on a cold cache: dompdf writes their metrics in place, so two
     * cold renders at once could read a half-written file and cache incomplete metrics.
     */
    private function renderBuildingCjkFontCache(string $html, string $paper, string $orientation, string $readyFile): string
    {
        return Cache::lock(self::FONT_CACHE_LOCK, 120)->block(60, function () use ($html, $paper, $orientation, $readyFile): string {
            $pdf = $this->renderWithDompdf($html, $paper, $orientation);

            touch($readyFile);

            return $pdf;
        });
    }

    /**
     * Collects dompdf's reference cycles after each render, which otherwise keep tens of MB of font
     * metrics alive in processes that render several PDFs.
     */
    private function renderWithDompdf(string $html, string $paper, string $orientation): string
    {
        $dompdf = new Dompdf($this->options());
        $dompdf->loadHtml($html);
        $dompdf->setPaper($paper, $orientation);
        $dompdf->render();
        $pdf = (string) $dompdf->output();

        unset($dompdf);
        gc_collect_cycles();

        return $pdf;
    }

    /**
     * Lets dompdf read only the bundled fonts, caches their metrics in storage and embeds only the glyphs used.
     * Images reach the PDFs as data URIs, so no other local path needs to be readable.
     */
    private function options(): Options
    {
        $options = new Options;
        $options->setChroot(resource_path('fonts'));
        $options->setFontDir(storage_path('fonts'));
        $options->setFontCache(storage_path('fonts'));
        $options->setIsFontSubsettingEnabled(true);

        return $options;
    }
}
