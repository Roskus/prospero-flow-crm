<?php

declare(strict_types=1);

namespace App\Services\SupplierInvoice;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;

/**
 * Reads an invoice file with local tools only (apt install poppler-utils tesseract-ocr tesseract-ocr-spa zbar-tools):
 * XML is parsed directly, a PDF gives its text with pdftotext (or OCR when it is a scan) and pictures go through
 * OCR. The Verifactu / TicketBAI QR, when there is one, overrides NIF, number, date and total with exact values.
 */
class InvoiceReader
{
    public function __construct(private readonly InvoiceParser $parser) {}

    /**
     * @return array<string, mixed> parsed data plus 'extractor' and 'raw_text'
     */
    public function read(string $path, ?string $ownVat = null): array
    {
        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        if ($extension === 'xml') {
            return [...$this->parser->fromXml(file_get_contents($path)), 'extractor' => 'xml', 'raw_text' => null];
        }

        $dir = sys_get_temp_dir().'/supplier-invoice-'.uniqid();
        File::makeDirectory($dir);
        try {
            $images = $extension === 'pdf' ? $this->renderPages($path, $dir) : [$path];
            $text = $extension === 'pdf' ? $this->run(['pdftotext', '-layout', $path, '-']) : '';
            $extractor = 'pdf';
            if (mb_strlen(trim($text)) < 30) {
                $text = implode("\n", array_map(fn (string $image) => $this->run(['tesseract', $image, '-', '-l', 'spa+eng', '--psm', '6']), $images));
                $extractor = 'ocr';
            }
            $qr = $this->parser->fromQr($this->run(['zbarimg', '-q', '--raw', ...$images]));
        } finally {
            File::deleteDirectory($dir);
        }

        return [
            ...$this->parser->fromText($text, $ownVat),
            ...array_filter($qr),
            'extractor' => $qr ? "$extractor+qr" : $extractor,
            'raw_text' => trim($text) ?: null,
        ];
    }

    /**
     * First two pages as PNG, enough for the QR (it goes in the first page) and for the OCR of a short invoice.
     */
    private function renderPages(string $pdf, string $dir): array
    {
        $this->run(['pdftoppm', '-r', '300', '-png', '-f', '1', '-l', '2', $pdf, "$dir/page"]);

        return glob("$dir/page*.png") ?: [];
    }

    /**
     * Output of a command; empty when it fails or is not installed, so a missing tool only means less data.
     */
    private function run(array $command): string
    {
        $result = Process::timeout(120)->run($command);

        return $result->successful() ? $result->output() : '';
    }
}
