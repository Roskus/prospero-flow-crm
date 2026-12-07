<?php

declare(strict_types=1);

namespace Tests\Unit\Services\SupplierInvoice;

use App\Services\SupplierInvoice\InvoiceParser;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class InvoiceParserTest extends TestCase
{
    private const string OWN_VAT = 'B87654325';

    private InvoiceParser $parser;

    protected function setUp(): void
    {
        parent::setUp();
        $this->parser = new InvoiceParser;
    }

    private function fixture(string $name): string
    {
        return file_get_contents(__DIR__.'/../../../Fixtures/supplier_invoice/'.$name);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function suministrosGarrafTexts(): array
    {
        return ['pdftotext -layout' => ['layout.txt'], 'tesseract of a photo' => ['ocr.txt']];
    }

    #[Test]
    #[DataProvider('suministrosGarrafTexts')]
    public function it_reads_supplier_number_dates_totals_and_lines_from_text(string $fixture): void
    {
        $data = $this->parser->fromText($this->fixture($fixture), self::OWN_VAT);

        $this->assertSame('B12345674', $data['supplier_vat']);
        $this->assertSame('SUMINISTROS GARRAF S.L.', $data['supplier_name']);
        $this->assertSame('F2026-0815', $data['invoice_number']);
        $this->assertSame('2026-12-03', $data['issue_date']);
        $this->assertSame('2027-01-02', $data['due_date']);
        $this->assertSame('EUR', $data['currency']);
        $this->assertSame([600.0, 126.0, 726.0], [$data['subtotal'], $data['tax_amount'], $data['total']]);
        $this->assertCount(3, $data['items']);
        $this->assertSame(['description' => 'Tóner HP 305A negro', 'quantity' => 2.0, 'unit_price' => 120.0, 'tax' => 21.0, 'amount' => 240.0], $data['items'][1]);
    }

    #[Test]
    public function it_reads_labels_on_the_same_line_and_dates_in_words(): void
    {
        $data = $this->parser->fromText($this->fixture('inline_labels.txt'), self::OWN_VAT);

        $this->assertSame('A81948077', $data['supplier_vat']);
        $this->assertSame('PI26123456789', $data['invoice_number']);
        $this->assertSame('2026-11-15', $data['issue_date']);
        $this->assertSame(146.75, $data['total']);
        $this->assertSame(25.47, $data['tax_amount']);
        $this->assertCount(4, $data['items']);
    }

    #[Test]
    public function the_nif_of_the_company_receiving_the_invoice_is_never_the_supplier(): void
    {
        $data = $this->parser->fromText("Cliente: Roskus S.L. NIF B87654325\nProveedor NIF B12345674", self::OWN_VAT);

        $this->assertSame('B12345674', $data['supplier_vat']);
    }

    #[Test]
    public function it_reads_facturae_and_ubl_xml_exactly(): void
    {
        $facturae = $this->parser->fromXml($this->fixture('facturae.xml'));
        $ubl = $this->parser->fromXml($this->fixture('ubl.xml'));

        $this->assertSame(['B12345674', 'F2026-0815', '2026-12-03', '2027-01-02', 726.0], [$facturae['supplier_vat'], $facturae['invoice_number'], $facturae['issue_date'], $facturae['due_date'], $facturae['total']]);
        $this->assertCount(2, $facturae['items']);
        $this->assertSame(['DE123456789', 'Acme Software GmbH', 'INV-2026-77', 99.0], [$ubl['supplier_vat'], $ubl['supplier_name'], $ubl['invoice_number'], $ubl['total']]);
        $this->assertSame('Licencia anual', $ubl['items'][0]['description']);
    }

    #[Test]
    public function it_reads_verifactu_and_ticketbai_qr_codes(): void
    {
        $verifactu = $this->parser->fromQr("other\nhttps://www2.agenciatributaria.gob.es/wlpl/TIKE-CONT/ValidarQR?nif=B12345674&numserie=F2026-0815&fecha=03-12-2026&importe=726.00\n");
        $ticketBai = $this->parser->fromQr('https://batuz.eus/QRTBAI/?id=TBAI-00000006Y-251019-btFpwP8dcLGAF-237&s=T&nf=27174&i=4.70&cr=007');

        $this->assertSame(['supplier_vat' => 'B12345674', 'invoice_number' => 'F2026-0815', 'issue_date' => '2026-12-03', 'total' => 726.0], $verifactu);
        $this->assertSame(['supplier_vat' => '00000006Y', 'invoice_number' => 'T27174', 'issue_date' => '2019-10-25', 'total' => 4.7], $ticketBai);
        $this->assertSame([], $this->parser->fromQr('https://example.com/?a=1'));
    }

    #[Test]
    public function it_validates_spanish_tax_ids_and_parses_both_amount_notations(): void
    {
        $this->assertTrue($this->parser->isValidVat('B12345674'));
        $this->assertTrue($this->parser->isValidVat('12345678Z'));
        $this->assertTrue($this->parser->isValidVat('X1234567L'));
        $this->assertFalse($this->parser->isValidVat('B12345675'));
        $this->assertSame('B12345674', $this->parser->vat('es-b 1234567.4'));
        $this->assertSame(1234.56, $this->parser->amount('1.234,56'));
        $this->assertSame(1234.56, $this->parser->amount('1,234.56'));
        $this->assertSame(1500.0, $this->parser->amount('1.500'));
    }
}
