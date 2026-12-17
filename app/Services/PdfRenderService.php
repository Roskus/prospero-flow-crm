<?php

declare(strict_types=1);

namespace App\Services;

use Dompdf\Dompdf;
use Dompdf\Options;

class PdfRenderService
{
    /**
     * Locales whose glyphs DejaVu Sans lacks and that render with the bundled Noto Sans JP font instead.
     */
    public const array CJK_LOCALES = ['ja'];

    public function render(string $html, string $paper = 'A4', string $orientation = 'portrait'): string
    {
        $dompdf = new Dompdf($this->options());
        $dompdf->loadHtml($html);
        $dompdf->setPaper($paper, $orientation);
        $dompdf->render();

        return (string) $dompdf->output();
    }

    public static function usesCjkFont(?string $locale = null): bool
    {
        return in_array($locale ?? app()->getLocale(), self::CJK_LOCALES, true);
    }

    /**
     * Lets dompdf read the bundled fonts, caches their metrics in storage and embeds only the glyphs used.
     */
    private function options(): Options
    {
        $options = new Options;
        $options->setChroot(base_path());
        $options->setFontDir(storage_path('fonts'));
        $options->setFontCache(storage_path('fonts'));
        $options->setIsFontSubsettingEnabled(true);

        return $options;
    }
}
