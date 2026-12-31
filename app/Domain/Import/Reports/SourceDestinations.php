<?php

namespace App\Domain\Import\Reports;

use App\Domain\Import\Models\ImportSource;
use App\Domain\Seo\Urls;

/**
 * „Fiecare URL sursă are o destinație sau o excepție explicită” (mandat §12, QA M2).
 *  - `new_path` devine adresa REALĂ a entității în limba sursei (ex. /en/foisor-x/ → /en/terase-foisoare/foisor-x/);
 *    adresa veche ajunge acolo prin rezolvarea dinamică a URL-urilor moștenite (PageController::resolve), iar cât timp
 *    limba nu e activată în `site.published_locales`, prin 302 către echivalentul în română (PublishedLocaleOnly).
 *  - o sursă importată a cărei entitate NU este publicată în limba ei nu are pagină publică: primește o excepție explicită
 *    (`exception_kind = withheld`, cu motiv) și apare în lista de excepții a reconcilierii. Conținutul rămâne importat.
 */
final class SourceDestinations
{
    public const WITHHELD = 'withheld';

    public const REASON_RATE = 'Importat, dar NEPUBLICAT (decizia 15): textul conține tariful generic pe m², interzis în HTML de mandatul §5. Răspunde 404 până la decizia proprietarului; conținutul literal este păstrat ca ciornă.';

    public const REASON_DRAFT = 'Importat, dar nepublicat în această limbă (ciornă): fără pagină publică până la publicarea din CMS.';

    /** @return array{paths:int,withheld:int,released:int} */
    public function sync(): array
    {
        $stats = ['paths' => 0, 'withheld' => 0, 'released' => 0];
        foreach (ImportSource::query()->where('type', 'page')->where('state', 'imported')->whereNotNull('entity_id')->with('entity')->get() as $src) {
            $entity = $src->entity;
            if (! $entity) {
                continue;
            }
            $meta = (array) $src->meta;
            $real = Urls::url($entity, $src->locale);
            if ($real !== null && $real !== $src->new_path) {
                $src->new_path = $real;
                $stats['paths']++;
            }
            $published = $entity->status === 'published' && in_array($src->locale, (array) $entity->published_locales, true);
            if (! $published) {
                $text = html_entity_decode(strip_tags((string) json_encode([$entity->blocks, $entity->description ?? null, $entity->summary], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)));
                $reason = AnomalyScanner::containsGenericRate($text) ? self::REASON_RATE : self::REASON_DRAFT;
                if (($meta['exception_kind'] ?? null) !== self::WITHHELD || $src->exception_reason !== $reason) {
                    $src->meta = ['exception_kind' => self::WITHHELD] + $meta;
                    $src->exception_reason = $reason;
                    $stats['withheld']++;
                }
            } elseif (($meta['exception_kind'] ?? null) === self::WITHHELD) {
                $src->meta = array_diff_key($meta, ['exception_kind' => 1]);
                $src->exception_reason = null;
                $stats['released']++;
            }
            if ($src->isDirty()) {
                $src->save();
            }
        }

        return $stats;
    }

    /** Sursa are o excepție explicită (stare „exception” sau conținut importat și reținut de la publicare). */
    public static function isException(ImportSource $src): bool
    {
        return $src->state === 'exception' || (($src->meta['exception_kind'] ?? null) === self::WITHHELD && filled($src->exception_reason));
    }
}
