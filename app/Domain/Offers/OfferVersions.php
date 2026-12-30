<?php

namespace App\Domain\Offers;

use App\Models\Offer;
use Illuminate\Support\Collection;

/** Comparison between two versions of an offer: lines added / removed / changed and totals. Client-safe (no cost). */
class OfferVersions
{
    public function __construct(private OfferDocumentData $data) {}

    /** @return Collection<int,Offer> */
    public function of(Offer $offer)
    {
        return Offer::where('number', $offer->number)->orderBy('version_no')->get();
    }

    /**
     * @return array{from:array,to:array,lines:array<int,array{change:string,key:string,from:?array,to:?array,fields:array}>,totals:array<string,array{from:mixed,to:mixed,changed:bool}>,sections:array}
     */
    public function diff(Offer $from, Offer $to): array
    {
        $a = $this->data->for($from);
        $b = $this->data->for($to);
        $la = $this->index($a);
        $lb = $this->index($b);

        $lines = [];
        foreach ($la as $key => $line) {
            if (! isset($lb[$key])) {
                $lines[] = ['change' => 'removed', 'key' => $key, 'from' => $line, 'to' => null, 'fields' => []];

                continue;
            }
            $fields = [];
            foreach (['description', 'unit', 'qty', 'unit_price_minor', 'line_total_minor', 'is_optional', 'counted', 'chapter'] as $f) {
                if ($line[$f] !== $lb[$key][$f]) {
                    $fields[] = $f;
                }
            }
            $lines[] = ['change' => $fields ? 'changed' : 'same', 'key' => $key, 'from' => $line, 'to' => $lb[$key], 'fields' => $fields];
        }
        foreach ($lb as $key => $line) {
            if (! isset($la[$key])) {
                $lines[] = ['change' => 'added', 'key' => $key, 'from' => null, 'to' => $line, 'fields' => []];
            }
        }

        $totals = [];
        foreach (['currency', 'vat_mode', 'vat_rate_bp', 'subtotal_minor', 'discount_minor', 'transport_minor', 'assembly_minor', 'vat_minor', 'total_minor'] as $k) {
            $totals[$k] = ['from' => $a['totals'][$k], 'to' => $b['totals'][$k], 'changed' => $a['totals'][$k] !== $b['totals'][$k]];
        }

        $sa = array_merge($a['sections_before'], $a['sections_after']);
        $sb = array_merge($b['sections_before'], $b['sections_after']);
        $sections = [];
        foreach (range(0, max(count($sa), count($sb)) - 1) as $i) {
            if (! isset($sa[$i]) && ! isset($sb[$i])) {
                continue;
            }
            $change = ! isset($sa[$i]) ? 'added' : (! isset($sb[$i]) ? 'removed' : ($sa[$i] == $sb[$i] ? 'same' : 'changed'));
            $sections[] = ['change' => $change, 'from' => $sa[$i] ?? null, 'to' => $sb[$i] ?? null];
        }

        return [
            'from' => ['id' => $from->id, 'version_no' => $from->version_no, 'status' => $from->status],
            'to' => ['id' => $to->id, 'version_no' => $to->version_no, 'status' => $to->status],
            'lines' => $lines,
            'totals' => $totals,
            'sections' => $sections,
        ];
    }

    /** Lines keyed by code (when present) or by description, with an occurrence counter for duplicates. */
    private function index(array $doc): array
    {
        $out = [];
        $seen = [];
        foreach ($doc['chapters'] as $ch) {
            foreach ($ch['lines'] as $l) {
                $base = $l['code'] ? 'code:'.$l['code'] : 'desc:'.mb_strtolower(trim($l['description']));
                $seen[$base] = ($seen[$base] ?? 0) + 1;
                $out[$base.'#'.$seen[$base]] = $l + ['chapter' => $ch['title']];
            }
        }

        return $out;
    }
}
