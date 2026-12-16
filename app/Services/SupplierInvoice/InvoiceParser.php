<?php

declare(strict_types=1);

namespace App\Services\SupplierInvoice;

use DOMDocument;
use DOMNode;
use DOMXPath;

/**
 * Turns the content of a supplier invoice into its data without AI: Facturae / UBL XML are read exactly, the
 * Verifactu / TicketBAI QR gives exact NIF, number, date and total, and plain text (pdftotext or OCR) is read
 * with heuristics for Spanish invoices.
 *
 * Every method returns the same keys: supplier_name, supplier_vat, invoice_number, issue_date, due_date (Y-m-d),
 * currency, subtotal, tax_amount, total and items (description, quantity, unit_price, tax, amount).
 */
class InvoiceParser
{
    private const string MONEY = '-?\d{1,3}(?:[.,\x{00A0}]?\d{3})*[.,]\d{2}(?![\d%])(?!\s*%)';

    private const string DATE = '\d{1,2}[\/\-.]\d{1,2}[\/\-.]\d{2,4}|\d{4}-\d{2}-\d{2}|\d{1,2}\s+de\s+[a-zé]+\s+(?:de\s+)?\d{4}';

    private const array MONTHS = ['enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];

    /**
     * Facturae or UBL, read namespace agnostic: a path 'A/B' is queried as *[local-name()='A']/*[local-name()='B'].
     */
    public function fromXml(string $xml): array
    {
        $dom = new DOMDocument;
        if (! @$dom->loadXML($xml, LIBXML_NONET)) {
            return [];
        }
        $xpath = new DOMXPath($dom);
        $get = function (string $path, ?DOMNode $context = null) use ($xpath, $dom): string {
            $query = preg_replace('/(\w+)/', "*[local-name()='$1']", $path);

            return trim($xpath->evaluate("string($query)", $context ?? $dom->documentElement));
        };
        $nodes = fn (string $path, ?DOMNode $context = null) => $xpath->query(preg_replace('/(\w+)/', "*[local-name()='$1']", $path), $context);

        return $dom->documentElement->localName === 'Facturae'
            ? $this->facturae($get, $nodes)
            : $this->ubl($get, $nodes);
    }

    private function facturae(callable $get, callable $nodes): array
    {
        $seller = $nodes('Parties/SellerParty')->item(0);
        $invoice = $nodes('Invoices/Invoice')->item(0);

        return [
            'supplier_vat' => $this->vat($get('TaxIdentification/TaxIdentificationNumber', $seller)),
            'supplier_name' => $get('LegalEntity/CorporateName', $seller)
                ?: trim($get('Individual/Name', $seller).' '.$get('Individual/FirstSurname', $seller)),
            'invoice_number' => $get('InvoiceHeader/InvoiceSeriesCode', $invoice).$get('InvoiceHeader/InvoiceNumber', $invoice),
            'issue_date' => $get('InvoiceIssueData/IssueDate', $invoice),
            'due_date' => $get('PaymentDetails/Installment/InstallmentDueDate', $invoice) ?: null,
            'currency' => $get('InvoiceIssueData/InvoiceCurrencyCode', $invoice),
            'subtotal' => (float) $get('InvoiceTotals/TotalGrossAmountBeforeTaxes', $invoice),
            'tax_amount' => (float) $get('InvoiceTotals/TotalTaxOutputs', $invoice),
            'total' => (float) $get('InvoiceTotals/InvoiceTotal', $invoice),
            'items' => array_map(fn (DOMNode $line) => [
                'description' => $get('ItemDescription', $line),
                'quantity' => (float) $get('Quantity', $line),
                'unit_price' => (float) $get('UnitPriceWithoutTax', $line),
                'tax' => (float) $get('TaxesOutputs/Tax/TaxRate', $line),
                'amount' => (float) $get('GrossAmount', $line),
            ], iterator_to_array($nodes('Items/InvoiceLine', $invoice))),
        ];
    }

    private function ubl(callable $get, callable $nodes): array
    {
        $party = $nodes('AccountingSupplierParty/Party')->item(0);

        return [
            'supplier_vat' => $this->vat($get('PartyTaxScheme/CompanyID', $party) ?: $get('PartyLegalEntity/CompanyID', $party)),
            'supplier_name' => $get('PartyLegalEntity/RegistrationName', $party) ?: $get('PartyName/Name', $party),
            'invoice_number' => $get('ID'),
            'issue_date' => $get('IssueDate'),
            'due_date' => ($get('DueDate') ?: $get('PaymentMeans/PaymentDueDate')) ?: null,
            'currency' => $get('DocumentCurrencyCode'),
            'subtotal' => (float) $get('LegalMonetaryTotal/TaxExclusiveAmount'),
            'tax_amount' => (float) $get('TaxTotal/TaxAmount'),
            'total' => (float) ($get('LegalMonetaryTotal/PayableAmount') ?: $get('LegalMonetaryTotal/TaxInclusiveAmount')),
            'items' => array_map(fn (DOMNode $line) => [
                'description' => $get('Item/Name', $line) ?: $get('Item/Description', $line),
                'quantity' => (float) $get('InvoicedQuantity', $line),
                'unit_price' => (float) $get('Price/PriceAmount', $line),
                'tax' => (float) $get('Item/ClassifiedTaxCategory/Percent', $line),
                'amount' => (float) $get('LineExtensionAmount', $line),
            ], iterator_to_array($nodes('InvoiceLine'))),
        ];
    }

    /**
     * Verifactu (AEAT) or TicketBAI QR payload; anything else gives an empty array. With several codes, one per
     * line as zbarimg prints them, the first invoice QR wins. The TicketBAI id is TBAI-<NIF>-<DDMMYY>-<hash>-<crc>.
     */
    public function fromQr(string $payload): array
    {
        $lines = preg_split('/\R/', trim($payload));
        if (count($lines) > 1) {
            return collect($lines)->map($this->fromQr(...))->first(fn (array $data) => $data) ?? [];
        }
        parse_str((string) parse_url(trim($payload), PHP_URL_QUERY), $query);

        if (isset($query['nif'], $query['numserie'])) {
            return [
                'supplier_vat' => $this->vat($query['nif']),
                'invoice_number' => $query['numserie'],
                'issue_date' => $this->date($query['fecha'] ?? ''),
                'total' => isset($query['importe']) ? (float) $query['importe'] : null,
            ];
        }

        if (preg_match('/^TBAI-([0-9A-Z]{9})-(\d{2})(\d{2})(\d{2})-/', $query['id'] ?? '', $match)) {
            return [
                'supplier_vat' => $match[1],
                'invoice_number' => ($query['s'] ?? '').($query['nf'] ?? ''),
                'issue_date' => "20$match[4]-$match[3]-$match[2]",
                'total' => isset($query['i']) ? (float) $query['i'] : null,
            ];
        }

        return [];
    }

    /**
     * Heuristic reading of the text of a PDF (pdftotext -layout) or of an OCR. $ownVat is the NIF of the company
     * receiving the invoice, so the customer's NIF is never taken as the supplier's.
     */
    public function fromText(string $text, ?string $ownVat = null): array
    {
        $lines = preg_split('/\R/u', $text);
        $vat = collect($this->vatsIn($text))->first(fn (string $vat) => $vat !== $this->vat((string) $ownVat));
        $subtotal = $this->amountAfter($lines, '/base\s+imponible|subtotal|total\s+base|importe\s+neto/i');
        $tax = $this->amountAfter($lines, '/\b(?:cuota\s+)?i\.?v\.?a\.?\b|impuestos|\bvat\b/i');
        $total = $this->amountAfter($lines, '/total\s+(?:factura|a\s+pagar|importe|eur|€)|importe\s+total|total\s+general/i')
            ?? $this->amountAfter($lines, '/(?<!sub)\btotal\b(?!\s*(?:base|iva|bruto|neto|impuestos))/i')
            ?? $this->maxAmount($text);

        return [
            'supplier_vat' => $vat,
            'supplier_name' => $this->supplierName($lines),
            'invoice_number' => $this->valueAfter($lines, '/n[º°o.]?\s*(?:de\s+)?factura|factura\s*(?:n[º°o.]*|n[úu]m(?:ero)?\.?)|n[úu]mero\s+(?:de\s+)?factura|invoice\s*(?:no\.?|number|#)|\bfactura\s*:/iu', '[A-Z0-9][A-Z0-9\-\/.]*\d[A-Z0-9\-\/]*'),
            'issue_date' => $this->date((string) $this->valueAfter($lines, '/fecha(?!\s*(?:de\s+)?(?:venc|vto|pago|entrega))(?:\s+(?:de\s+)?(?:factura|emisi[óo]n|expedici[óo]n))?|\bdate\b/iu', self::DATE))
                ?? $this->date(preg_match('/'.self::DATE.'/iu', $text, $m) ? $m[0] : ''),
            'due_date' => $this->date((string) $this->valueAfter($lines, '/vencimiento|fecha\s+(?:de\s+)?(?:vto|pago)|due\s+date/iu', self::DATE)),
            'currency' => $this->currency($text),
            'subtotal' => $subtotal,
            'tax_amount' => $tax ?? ($subtotal && $total ? round($total - $subtotal, 2) : null),
            'total' => $total,
            'items' => $this->items($lines),
        ];
    }

    /**
     * Normalized tax id: upper case, without spaces, dots, dashes or the ES prefix.
     */
    public function vat(string $vat): string
    {
        return preg_replace('/^ES(?=[0-9A-Z]{9}$)/', '', strtoupper(preg_replace('/[\s.\-]/', '', $vat)));
    }

    /**
     * Valid Spanish NIF / NIE / CIF found in the text, in order of appearance.
     */
    public function vatsIn(string $text): array
    {
        preg_match_all('/\b(?:ES[\s\-]?)?([A-HJNP-SUVW][\s\-.]?\d{7}[\s\-.]?[0-9A-J]|\d{8}[\s\-]?[A-Z]|[XYZ][\s\-]?\d{7}[\s\-]?[A-Z])\b/', strtoupper($text), $matches);

        return array_values(array_unique(array_filter(array_map($this->vat(...), $matches[1]), $this->isValidVat(...))));
    }

    public function isValidVat(string $vat): bool
    {
        if (preg_match('/^[XYZ0-9]\d{7}[A-Z]$/', $vat)) {
            $number = (int) strtr(substr($vat, 0, 8), ['X' => '0', 'Y' => '1', 'Z' => '2']);

            return $vat[8] === 'TRWAGMYFPDXBNJZSQVHLCKE'[$number % 23];
        }

        $sum = 0;
        foreach (str_split(substr($vat, 1, 7)) as $i => $digit) {
            $sum += $i % 2 ? (int) $digit : array_sum(str_split((string) ($digit * 2)));
        }
        $control = (10 - $sum % 10) % 10;

        return in_array($vat[8], [(string) $control, 'JABCDEFGHI'[$control]], true);
    }

    /**
     * Amount in Spanish (1.234,56) or English (1,234.56) notation; without decimals, or with a dot followed by three
     * digits (Spanish thousands), it is an integer.
     */
    public function amount(string $value): float
    {
        $value = preg_replace('/[^\d,.\-]/u', '', $value);
        $decimal = max((int) strrpos($value, ','), (int) strrpos($value, '.'));
        if ($decimal === 0 || ($value[$decimal] === '.' && strlen($value) - $decimal === 4)) {
            return (float) preg_replace('/[,.]/', '', $value);
        }

        return (float) (preg_replace('/[,.]/', '', substr($value, 0, $decimal)).'.'.substr($value, $decimal + 1));
    }

    public function date(string $value): ?string
    {
        $value = mb_strtolower(trim($value));
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m)) {
            [, $year, $month, $day] = $m;
        } elseif (preg_match('/^(\d{1,2})[\/\-.](\d{1,2})[\/\-.](\d{2,4})$/', $value, $m)) {
            [, $day, $month, $year] = $m;
        } elseif (preg_match('/^(\d{1,2})\s+de\s+([a-zé]+)\s+(?:de\s+)?(\d{4})$/u', $value, $m)) {
            [$day, $month, $year] = [$m[1], array_search($m[2], self::MONTHS) + 1, $m[3]];
        } else {
            return null;
        }
        $year = strlen((string) $year) === 2 ? "20$year" : $year;

        return checkdate((int) $month, (int) $day, (int) $year) ? sprintf('%04d-%02d-%02d', $year, $month, $day) : null;
    }

    /**
     * Value matching $pattern after a label: on the same line, or in the next line under the label (table headers).
     */
    private function valueAfter(array $lines, string $label, string $pattern): ?string
    {
        foreach ($lines as $i => $line) {
            if (! preg_match($label, $line, $match, PREG_OFFSET_CAPTURE)) {
                continue;
            }
            $end = $match[0][1] + strlen($match[0][0]);
            if (preg_match("/^[^\\d\\n]{0,40}?($pattern)/iu", substr($line, $end), $value)) {
                return $value[1];
            }
            $below = substr($this->nextLine($lines, $i), max(0, $match[0][1] - 3));
            if (preg_match("/^\\S*?\\s*($pattern)/iu", $below, $value)) {
                return $value[1];
            }
        }

        return null;
    }

    /**
     * Last amount of the line of the label, or the amount under it, searching from the bottom up (totals go last).
     */
    private function amountAfter(array $lines, string $label): ?float
    {
        foreach (array_reverse($lines, true) as $i => $line) {
            if (! preg_match($label, $line, $match, PREG_OFFSET_CAPTURE)) {
                continue;
            }
            $after = substr($line, $match[0][1]);
            if (preg_match_all('/'.self::MONEY.'/u', $after, $amounts)) {
                return $this->amount(end($amounts[0]));
            }
            $below = substr($this->nextLine($lines, $i), max(0, $match[0][1] - 3));
            if (preg_match('/^\s*('.self::MONEY.')/u', $below, $amount)) {
                return $this->amount($amount[1]);
            }
        }

        return null;
    }

    private function nextLine(array $lines, int $i): string
    {
        return collect(array_slice($lines, $i + 1, 3))->first(fn (string $line) => trim($line) !== '') ?? '';
    }

    private function maxAmount(string $text): ?float
    {
        preg_match_all('/'.self::MONEY.'/u', $text, $amounts);

        return $amounts[0] ? max(array_map($this->amount(...), $amounts[0])) : null;
    }

    private function currency(string $text): ?string
    {
        return match (true) {
            (bool) preg_match('/€|\bEUR\b/u', $text) => 'EUR',
            (bool) preg_match('/\bUSD\b|US\$/', $text) => 'USD',
            (bool) preg_match('/£|\bGBP\b/u', $text) => 'GBP',
            (bool) preg_match('/\bARS\b/', $text) => 'ARS',
            (bool) preg_match('/\bMXN\b/', $text) => 'MXN',
            default => null,
        };
    }

    /**
     * Company name (up to its S.L., S.A., ...) of the first line that has one and is not the customer's,
     * otherwise the first line of the document.
     */
    private function supplierName(array $lines): ?string
    {
        $lines = array_values(array_filter(array_map(trim(...), $lines)));
        $company = collect($lines)
            ->map(fn (string $line) => preg_match('/cliente|destinatario|facturar\s+a|bill\s+to/i', $line) ? null
                : (preg_match('/^(.*?\b(?:S\.?\s?L\.?U?|S\.?\s?A\.?U?|S\.?\s?COOP|SLL|LTD|GMBH)\b\.?)/i', $line, $match) ? $match[1] : null))
            ->first(fn (?string $name) => $name !== null);

        return $company ?? (isset($lines[0]) ? preg_split('/\s{3,}/', $lines[0])[0] : null);
    }

    /**
     * Rows between the header of the detail table and the totals. Each row is "description  numbers...", the last
     * number is the amount; with three or more numbers the first one is the quantity and the one before the
     * amount the unit price. A row without numbers continues the description of the previous one.
     */
    private function items(array $lines): array
    {
        $items = [];
        $inTable = false;
        foreach ($lines as $line) {
            if (! $inTable) {
                $inTable = (bool) preg_match('/descripci[óo]n|concepto|art[íi]culo|detalle|description/iu', $line);

                continue;
            }
            if (preg_match('/base\s+imponible|subtotal|\btotal\b|forma\s+de\s+pago|observaciones/iu', $line)) {
                break;
            }
            if (! preg_match('/^\s*(\S.*?\D)\s+((?:-?\d[\d.,]*\s*%?\s*€?\s*)+)$/u', $line, $row)) {
                if (trim($line) !== '' && $items) {
                    $items[array_key_last($items)]['description'] .= ' '.trim($line);
                }

                continue;
            }
            preg_match_all('/-?\d+(?:[.,]\d+)*\s*%?/', $row[2], $numbers);
            $tax = collect($numbers[0])->first(fn (string $n) => str_contains($n, '%'));
            $numbers = array_values(array_map($this->amount(...), array_filter($numbers[0], fn (string $n) => ! str_contains($n, '%'))));
            $count = count($numbers);
            if ($count === 0) {
                continue;
            }
            $items[] = [
                'description' => trim($row[1]),
                'quantity' => $count >= 3 ? $numbers[0] : null,
                'unit_price' => $count >= 2 ? $numbers[$count - 2] : null,
                'tax' => $tax ? $this->amount($tax) : null,
                'amount' => $numbers[$count - 1],
            ];
        }

        return $items;
    }
}
