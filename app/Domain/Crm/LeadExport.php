<?php

namespace App\Domain\Crm;

use App\Models\Lead;
use Illuminate\Database\Eloquent\Builder;

/** CSV export of requests (UTF-8 with BOM, `;` separator for Excel RO). Requires the `export.leads` ability at the call site. */
class LeadExport
{
    public const HEADERS = ['Referință', 'Data', 'Status', 'Prioritate', 'Scor', 'Sursă', 'Nume', 'Telefon', 'E-mail', 'Localitate', 'Țară', 'Limbă', 'Model', 'Suprafață m²',
        'Estimare', 'Monedă', 'Responsabil', 'Următoarea acțiune', 'Motiv pierdere', 'UTM sursă', 'UTM campanie', 'Pagină'];

    /** @param Builder<Lead> $query */
    public function toCsv(Builder $query): string
    {
        $out = fopen('php://temp', 'w+');
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, self::HEADERS, ';', '"', '');
        $query->with(['item', 'assignee'])->orderBy('id')->chunk(500, function ($leads) use ($out) {
            foreach ($leads as $l) {
                fputcsv($out, array_map([self::class, 'safe'], [
                    $l->reference, $l->created_at?->timezone(config('podreg.display_timezone'))->format('Y-m-d H:i'), $l->status->label(),
                    LeadPipeline::PRIORITIES[$l->effectivePriority()] ?? $l->effectivePriority(), $l->score, $l->source, $l->name, $l->phone, $l->email,
                    $l->location, $l->country, $l->locale, $l->item?->t('title', 'ro'), $l->sqm,
                    $l->estimate_total_minor !== null ? number_format($l->estimate_total_minor / 100, 2, ',', '') : null, $l->estimate_currency,
                    $l->assignee?->name, $l->next_action, $l->lost_reason, $l->utm['utm_source'] ?? null, $l->utm['utm_campaign'] ?? null, $l->page_url,
                ]), ';', '"', '');
            }
        });
        rewind($out);

        return (string) stream_get_contents($out);
    }

    /** Neutralise spreadsheet formula injection in user-supplied text. */
    public static function safe(mixed $v): string
    {
        $s = (string) $v;

        return $s !== '' && in_array($s[0], ['=', '+', '-', '@', "\t", "\r"], true) && ! is_numeric($s) ? "'".$s : $s;
    }
}
