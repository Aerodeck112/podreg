<?php

namespace App\Domain\Chat\Knowledge;

use App\Domain\Chat\ChatSettings;
use App\Domain\Seo\Urls;
use App\Domain\Shop\ShopUrl;
use App\Models\CatalogItem;
use App\Models\Category;
use App\Models\Chat\KnowledgeChunk;
use App\Models\Chat\KnowledgeTerm;
use App\Models\Faq;
use App\Models\Page;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Construiește indexul local DOAR din informații publicate:
 *   CatalogItem / Page / Category publicate în limba respectivă, Faq cu approved_for_ai = true, fișa SKU vizibilă public.
 * Nu indexează: prețuri (se citesc live din PricingService), surse interne, SEO, câmpuri de lucru.
 * `sync()` este idempotent: șterge bucățile entității și le reconstruiește (sau doar le șterge dacă nu mai e publică).
 */
class Indexer
{
    public const TYPES = ['item' => CatalogItem::class, 'page' => Page::class, 'category' => Category::class, 'faq' => Faq::class, 'sku' => 'App\Models\Shop\Sku'];

    public const TYPE_LABELS = ['item' => 'Model', 'page' => 'Pagină', 'category' => 'Categorie', 'faq' => 'Întrebare aprobată', 'sku' => 'Produs finit'];

    private const BLOCK_SKIP_KEYS = ['url', 'button_url', 'href', 'src', 'layout', 'style', 'provider', 'form', 'media_ids', 'media_id', 'type', 'anchor', 'id', 'embed', 'video_id', 'icon', 'variant', 'align'];

    public static function typeOf(Model $m): ?string
    {
        foreach (self::TYPES as $type => $class) {
            if ($m instanceof $class) {
                return $type;
            }
        }

        return null;
    }

    public static function locales(): array
    {
        return array_keys((array) config('podreg.locales', ['ro' => []]));
    }

    public function sync(Model $m): int
    {
        $type = self::typeOf($m);
        if ($type === null || ! $m->getKey()) {
            return 0;
        }

        return DB::transaction(function () use ($m, $type) {
            $this->purge($type, (int) $m->getKey());
            DB::table('knowledge_dirty')->where('source_type', $type)->where('source_id', $m->getKey())->delete();
            $n = 0;
            if (method_exists($m, 'trashed') && $m->trashed()) {
                return 0;
            }
            foreach (self::locales() as $locale) {
                foreach ($this->chunksFor($type, $m, $locale) as $chunk) {
                    $n += $this->store($type, $m, $locale, $chunk) ? 1 : 0;
                }
            }

            return $n;
        });
    }

    public function purge(string $type, int $id): void
    {
        $ids = KnowledgeChunk::where('source_type', $type)->where('source_id', $id)->pluck('id');
        if ($ids->isNotEmpty()) {
            KnowledgeTerm::whereIn('chunk_id', $ids)->delete();
            KnowledgeChunk::whereIn('id', $ids)->delete();
        }
    }

    public function markDirty(string $type, int $id): void
    {
        DB::table('knowledge_dirty')->insertOrIgnore(['source_type' => $type, 'source_id' => $id, 'created_at' => now()]);
    }

    /** Job scurt pentru cron: reindexează ce a fost editat. */
    public function processDirty(int $limit = 40): int
    {
        $rows = DB::table('knowledge_dirty')->orderBy('id')->limit($limit)->get();
        foreach ($rows as $row) {
            $class = self::TYPES[$row->source_type] ?? null;
            $model = $class && class_exists($class) ? $this->find($class, (int) $row->source_id) : null;
            $model ? $this->sync($model) : $this->purge($row->source_type, (int) $row->source_id);
            DB::table('knowledge_dirty')->where('id', $row->id)->delete();
        }

        return $rows->count();
    }

    /** Reconstrucție completă (manual din panou sau noaptea): prinde și modificările făcute fără evenimente de model. */
    public function rebuild(): array
    {
        $counts = [];
        $seen = [];
        foreach (self::TYPES as $type => $class) {
            if (! class_exists($class)) {
                continue;
            }
            $counts[$type] = 0;
            $q = $class::query();
            $q->orderBy('id')->chunkById(100, function ($models) use (&$counts, &$seen, $type) {
                foreach ($models as $m) {
                    $counts[$type] += $this->sync($m);
                    $seen[$type][] = $m->getKey();
                }
            });
            // bucăți rămase de la entități șterse definitiv
            KnowledgeChunk::where('source_type', $type)->when(! empty($seen[$type]), fn ($q) => $q->whereNotIn('source_id', $seen[$type]))
                ->distinct()->pluck('source_id')->each(fn ($id) => $this->purge($type, (int) $id));
        }
        DB::table('knowledge_dirty')->delete();

        return $counts;
    }

    /** Verificare la citire: sursa bucății mai este publică ACUM în limba ei? Dacă nu, bucățile dispar pe loc. */
    public function stillPublic(KnowledgeChunk $chunk): bool
    {
        $class = self::TYPES[$chunk->source_type] ?? null;
        $m = $class && class_exists($class) ? $this->find($class, (int) $chunk->source_id) : null;
        if ($m && $this->indexable($chunk->source_type, $m, $chunk->locale)) {
            return true;
        }
        $this->purge($chunk->source_type, (int) $chunk->source_id);

        return false;
    }

    public function indexable(string $type, Model $m, string $locale): bool
    {
        if (method_exists($m, 'trashed') && $m->trashed()) {
            return false;
        }
        switch ($type) {
            case 'faq':
                /** @var Faq $m */
                if (! $m->approved_for_ai || blank($m->t('question', $locale, false)) || blank($m->t('answer', $locale, false))) {
                    return false;
                }
                $subject = $m->subject_type ? $m->subject : null;
                if ($m->subject_type && (! $subject || ! method_exists($subject, 'isPublishedIn') || ! $subject->isPublishedIn($locale))) {
                    return false; // întrebare legată de un model nepublicat: nu se folosește
                }

                return ! $this->pathExcluded($this->url($type, $m, $locale));
            case 'sku':
                $readiness = 'App\Domain\Shop\SkuReadiness';

                return class_exists($readiness) && app($readiness)->pageVisible($m, $locale) && ! $this->pathExcluded($this->url($type, $m, $locale));
            default:
                return $m->isPublishedIn($locale) && ! $this->pathExcluded($this->url($type, $m, $locale));
        }
    }

    public function url(string $type, Model $m, string $locale): ?string
    {
        try {
            return match ($type) {
                'faq' => $m->subject_type && $m->subject ? Urls::url($m->subject, $locale) : null,
                'sku' => class_exists('App\Domain\Shop\ShopUrl') ? (parse_url((string) ShopUrl::product($locale), PHP_URL_PATH) ?: null) : null,
                default => Urls::url($m, $locale),
            };
        } catch (\Throwable) {
            return null;
        }
    }

    /** @return array<int,array{kind:string,title:string,body:string,item_id:?int}> */
    public function chunksFor(string $type, Model $m, string $locale): array
    {
        if (! $this->indexable($type, $m, $locale)) {
            return [];
        }
        $title = match ($type) {
            'faq' => self::plain((string) $m->t('question', $locale, false)),
            'sku' => (string) ($m->c('title', $locale) ?: $m->item?->t('title', $locale, false) ?: 'Tiny House 22 m²'),
            default => (string) $m->t('title', $locale, false),
        };
        if ($title === '') {
            return []; // traducere incompletă: nu se publică
        }
        $itemId = match ($type) {
            'item' => (int) $m->id,
            'faq' => $m->subject instanceof CatalogItem ? (int) $m->subject_id : null,
            'sku' => (int) $m->catalog_item_id,
            default => null,
        };
        $chunks = [];
        $add = function (string $kind, string $body) use (&$chunks, $title, $itemId) {
            $body = trim(preg_replace('/[ \t]+/u', ' ', $body) ?? '');
            if ($body !== '' && ! $this->phraseExcluded($title.' '.$body)) {
                $chunks[] = ['kind' => $kind, 'title' => $title, 'body' => $body, 'item_id' => $itemId];
            }
        };

        if ($type === 'faq') {
            $add('faq', self::plain((string) $m->t('answer', $locale, false)));

            return $chunks;
        }
        if ($type === 'sku') {
            foreach ($this->split(implode("\n", $this->strings((array) ($m->content[$locale] ?? [])))) as $part) {
                $add('text', $part);
            }

            return $chunks;
        }

        $summary = self::plain((string) $m->t('summary', $locale, false));
        if ($type === 'item') {
            /** @var CatalogItem $m */
            $add('overview', trim($summary."\n".implode("\n", $this->specLines($m, $locale))));
            $add('package', implode("\n", $this->packageLines($m, $locale)));
            $text = self::plain((string) $m->t('description', $locale, false));
        } else {
            $add('overview', $summary);
            $text = '';
        }
        $text .= "\n".implode("\n", $this->blockTexts((array) ($m->t('blocks', $locale, false) ?? [])));
        foreach ($this->split($text) as $part) {
            $add('text', $part);
        }

        return $chunks;
    }

    private function store(string $type, Model $m, string $locale, array $c): bool
    {
        $freq = Tokenizer::frequencies($c['body'], $locale);
        foreach (Tokenizer::frequencies($c['title'], $locale) as $t => $n) {
            $freq[$t] = ($freq[$t] ?? 0) + 3 * $n; // titlul cântărește mai mult
        }
        if ($freq === []) {
            return false;
        }
        $chunk = KnowledgeChunk::create([
            'locale' => $locale, 'source_type' => $type, 'source_id' => $m->getKey(), 'catalog_item_id' => $c['item_id'],
            'kind' => $c['kind'], 'title' => mb_substr($c['title'], 0, 300), 'url' => $this->url($type, $m, $locale),
            'body' => $c['body'], 'length' => array_sum($freq),
        ]);
        $rows = [];
        foreach ($freq as $term => $tf) {
            $rows[] = ['chunk_id' => $chunk->id, 'locale' => $locale, 'term' => (string) $term, 'tf' => min(65535, $tf)];
        }
        foreach (array_chunk($rows, 200) as $part) {
            KnowledgeTerm::insert($part);
        }

        return true;
    }

    private function specLines(CatalogItem $m, string $locale): array
    {
        $l = fn (string $k) => trans('chat.spec.'.$k, [], $locale);
        $m2 = fn ($v) => rtrim(rtrim(number_format((float) $v, 2, ',', '.'), '0'), ',').' m²';
        $lines = [];
        foreach (['area_built_m2' => 'area_built', 'area_useful_m2' => 'area_useful', 'area_gross_m2' => 'area_gross'] as $field => $key) {
            if ($m->{$field} !== null) {
                $lines[] = $l($key).': '.$m2($m->{$field}).'.';
            }
        }
        if ($m->area_terrace_m2 !== null) {
            $lines[] = $l('area_terrace').': '.$m2($m->area_terrace_m2).($m->terrace_is_optional ? ' ('.$l('optional').')' : '').'.';
        }
        foreach (['levels', 'rooms', 'dimensions', 'wood_species', 'wood_sections'] as $field) {
            if (filled($m->{$field})) {
                $lines[] = $l($field).': '.$m->{$field}.'.';
            }
        }
        foreach (['walls', 'insulation', 'joinery', 'finishes', 'destination'] as $field) {
            $v = implode('; ', $this->strings((array) ($m->t($field, $locale, false) ?? [])));
            if ($v !== '') {
                $lines[] = $l($field).': '.$v.'.';
            }
        }

        return $lines;
    }

    private function packageLines(CatalogItem $m, string $locale): array
    {
        $m->loadMissing(['package', 'options']);
        $l = fn (string $k) => trans('chat.spec.'.$k, [], $locale);
        $p = $m->package;
        $lines = [];
        if ($p && filled($pt = $p->t('title', $locale, false))) {
            $lines[] = rtrim((string) $pt, '.').'.';
            if (filled($ps = $p->t('summary', $locale, false))) {
                $lines[] = (string) $ps;
            }
        }
        $pick = fn (string $f) => $this->strings((array) ($m->t($f, $locale, false) ?: ($p?->t($f, $locale, false) ?? [])));
        $inc = $pick('includes');
        foreach ($m->options->where('is_active', true)->where('kind', 'included') as $o) {
            if (filled($t = $o->t('title', $locale, false))) {
                $inc[] = (string) $t;
            }
        }
        if ($inc) {
            $lines[] = $l('includes').': '.implode('; ', $inc).'.';
        }
        if ($exc = $pick('excludes')) {
            $lines[] = $l('excludes').': '.implode('; ', $exc).'.';
        }
        foreach ($m->options->where('is_active', true)->where('kind', 'optional') as $o) {
            if (filled($t = $o->t('title', $locale, false))) {
                $lines[] = $l('optional_extra').': '.$t.'. '.self::plain((string) $o->t('description', $locale, false));
            }
        }
        foreach (['conditions', 'delivery'] as $f) {
            if ($v = $pick($f)) {
                $lines[] = $l($f).': '.implode('; ', $v).'.';
            }
        }

        return $lines;
    }

    /** @return string[] */
    private function blockTexts(array $blocks): array
    {
        $out = [];
        foreach ($blocks as $b) {
            if (! is_array($b) || ($b['enabled'] ?? true) === false) {
                continue; // blocul dezactivat nu e public
            }
            $data = (array) ($b['data'] ?? []);
            if (($b['type'] ?? '') === 'faq') {
                foreach ((array) ($data['items'] ?? []) as $it) {
                    $out[] = trim(self::plain((string) ($it['q'] ?? '')).' '.self::plain((string) ($it['a'] ?? '')));
                }

                continue;
            }
            if (in_array($b['type'] ?? '', ['specs_table', 'table'], true)) {
                foreach ((array) ($data['rows'] ?? []) as $row) {
                    $out[] = implode(': ', array_map(fn ($c) => self::plain((string) $c), array_filter((array) $row, 'is_scalar'))).'.';
                }

                continue;
            }
            foreach ($this->strings($data) as $s) {
                $out[] = $s;
            }
        }

        return array_values(array_filter($out));
    }

    /** @return string[] toate textele dintr-o structură (fără URL-uri, ID-uri, chei tehnice) */
    private function strings(array $data): array
    {
        $out = [];
        foreach ($data as $k => $v) {
            if (is_string($k) && in_array($k, self::BLOCK_SKIP_KEYS, true)) {
                continue;
            }
            if (is_array($v)) {
                array_push($out, ...$this->strings($v));
            } elseif (is_string($v) && ! preg_match('#^(https?:)?//|^/[\w/-]*$|^[\w.-]+\.(jpe?g|png|webp|avif|svg|pdf|mp4)$#i', trim($v))) {
                $s = self::plain($v);
                if (mb_strlen($s) >= 3) {
                    $out[] = $s;
                }
            }
        }

        return $out;
    }

    /** @return string[] bucăți de cel mult ~chunk_chars, tăiate la propoziție */
    private function split(string $text): array
    {
        $max = (int) config('chat.search.chunk_chars', 700);
        $out = [];
        $cur = '';
        foreach (Tokenizer::sentences($text) as $s) {
            if ($cur !== '' && mb_strlen($cur) + mb_strlen($s) + 1 > $max) {
                $out[] = $cur;
                $cur = '';
            }
            $cur = ltrim($cur.' '.mb_substr($s, 0, $max * 2));
        }
        if (trim($cur) !== '') {
            $out[] = $cur;
        }

        return $out;
    }

    public static function plain(string $html): string
    {
        $t = preg_replace('#<(br|/p|/li|/h[1-6]|/div|/tr)\b[^>]*>#i', "$0\n", $html) ?? $html;
        $t = html_entity_decode(strip_tags($t), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $t = preg_replace('/[ \t\x{00A0}]+/u', ' ', $t) ?? $t;

        return trim(preg_replace('/\s*\n\s*/u', "\n", $t) ?? $t);
    }

    private function pathExcluded(?string $url): bool
    {
        if ($url === null) {
            return false;
        }
        $path = '/'.trim((string) parse_url($url, PHP_URL_PATH), '/').'/';
        foreach (ChatSettings::list('exclusions.paths') as $p) {
            $p = '/'.trim(rtrim($p, '*'), '/').'/'; // „/blog/*” și „/blog/” înseamnă același lucru: tot ce începe așa
            if ($p !== '//' && (str_starts_with($path, $p) || str_contains($path, $p))) {
                return true;
            }
        }

        return false;
    }

    private function phraseExcluded(string $text): bool
    {
        $norm = Tokenizer::normalize($text);
        foreach (ChatSettings::list('exclusions.phrases') as $p) {
            if (str_contains($norm, Tokenizer::normalize($p))) {
                return true;
            }
        }

        return false;
    }

    private function find(string $class, int $id): ?Model
    {
        $q = $class::query();

        return $q->find($id);
    }
}
