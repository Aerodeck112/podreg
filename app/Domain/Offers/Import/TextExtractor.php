<?php

namespace App\Domain\Offers\Import;

use Illuminate\Support\Facades\Process;

/**
 * Proposed extraction from unstructured text / PDF text. Plain regular expressions — no AI, no guessing:
 * every proposed line is marked „de validat” and nothing becomes sendable until a human confirms it.
 */
class TextExtractor
{
    private const UNITS = 'buc|buc\.|m2|m²|mp|m3|m³|mc|ml|m|kg|t|set|pachet|ore|h|zi|zile|pcs|l';

    /**
     * @return array{lines:array<int,array<string,mixed>>,declared_total:?string,unparsed:string[]}
     */
    public function propose(string $text): array
    {
        $num = '-?\d{1,3}(?:[ .\x{00A0}]\d{3})*(?:,\d{1,3})?|-?\d+(?:[.,]\d{1,3})?';
        $lines = [];
        $unparsed = [];
        $declared = null;
        foreach (preg_split('/\R/u', $text) as $raw) {
            $line = trim(preg_replace('/[ \t]+/u', ' ', $raw));
            if ($line === '') {
                continue;
            }
            if (preg_match('/^(total(?:\s+general)?|total\s+f[aă]r[aă]\s+tva|grand\s+total)\b[^\d\-]*('.$num.')/iu', $line, $m)) {
                $declared = $m[2];

                continue;
            }
            if (preg_match('/^(subtotal|tva|vat|discount|reducere)\b/iu', $line)) {
                continue;
            }
            // "<description> <qty> [unit] <unit price> [<line total>]"
            if (preg_match('/^(?:(?<pos>\d{1,3})[.)]\s+)?(?<desc>.+?)\s+(?<qty>'.$num.')\s*(?<unit>'.self::UNITS.')?\s+(?:x\s*)?(?<price>'.$num.')(?:\s+(?<total>'.$num.'))?\s*(?:lei|ron|eur|€)?$/iu', $line, $m)
                && preg_match('/\p{L}{3,}/u', $m['desc'])) {
                $lines[] = [
                    'description' => trim($m['desc'], " \t-–:;"), 'unit' => ($m['unit'] ?? '') !== '' ? $m['unit'] : null,
                    'qty_raw' => $m['qty'], 'unit_price_raw' => $m['price'], 'line_total_raw' => ($m['total'] ?? '') !== '' ? $m['total'] : null,
                    'status' => 'de_validat', 'source_line' => $line,
                ];

                continue;
            }
            if (preg_match('/\d/', $line)) {
                $unparsed[] = $line;
            }
        }

        return ['lines' => $lines, 'declared_total' => $declared, 'unparsed' => $unparsed];
    }

    /** Converts a proposal into importer rows (headers + mapping), so the same total checks apply. */
    public function toRows(array $proposal): array
    {
        $rows = array_map(fn ($l) => [$l['description'], $l['unit'], $l['qty_raw'], $l['unit_price_raw'], $l['line_total_raw']], $proposal['lines']);

        return ['headers' => ['Descriere', 'UM', 'Cantitate', 'Preț unitar', 'Valoare'], 'rows' => $rows,
            'mapping' => ['chapter' => null, 'code' => null, 'description' => 0, 'unit' => 1, 'qty' => 2, 'unit_price' => 3, 'line_total' => 4]];
    }

    /** Text layer of a PDF through `pdftotext` when the server has it (shared hosting usually does not). */
    public function pdfToText(string $absolutePath): ?string
    {
        try {
            $r = Process::timeout(20)->run(['pdftotext', '-layout', '-enc', 'UTF-8', $absolutePath, '-']);

            return $r->successful() ? $r->output() : null;
        } catch (\Throwable) {
            return null;
        }
    }
}
