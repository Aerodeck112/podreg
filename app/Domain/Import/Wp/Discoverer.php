<?php

namespace App\Domain\Import\Wp;

use App\Domain\Import\Http\PoliteClient;
use App\Domain\Import\Models\ImportSource;
use App\Domain\Import\Support\ImportJournal;
use App\Domain\Import\Support\RawArchive;
use App\Domain\Import\Support\UrlTool;

/**
 * Descoperă sursele site-ului vechi din: CSV, URL-urile mandatului, robots.txt, sitemap-uri, REST public,
 * meniuri/subsol, hreflang și linkurile interne ale paginilor preluate (crawl limitat, politicos).
 */
class Discoverer
{
    /** @var array<string,mixed> */
    public array $facts = [];

    public function __construct(private PoliteClient $http, private ImportJournal $journal) {}

    /** @param array{crawl?:bool,limit?:int,rest?:bool,refetch?:bool} $opts */
    public function run(array $opts = []): array
    {
        $base = rtrim((string) config('import.base_url'), '/').'/';
        $this->probeDomain($base);
        $origin = $this->facts['canonical_origin'] ?? rtrim($base, '/');

        // 1. CSV
        foreach ($this->csvRows() as $row) {
            $src = $this->record($row['url'], 'csv');
            if ($src) {
                $src->in_csv = true;
                $src->csv_price_signal = $row['price'] ?: null;
                $src->mergeMeta(['csv_id' => $row['id'], 'csv_check' => $row['check']]);
                $src->save();
            }
        }
        // 2. Mandat §3.1
        foreach (config('import.mandate_paths', []) as $path) {
            $this->record($origin.$path, 'mandate')?->save();
        }
        // 3. robots + sitemap-uri
        $robots = $this->http->robotsFor($origin);
        $this->facts['robots_sitemaps'] = $robots->sitemaps;
        $sitemaps = array_unique(array_merge($robots->sitemaps, array_map(fn ($p) => $origin.$p, config('import.sitemap_candidates', []))));
        $seen = [];
        while ($sitemaps) {
            $sm = array_shift($sitemaps);
            if (isset($seen[$sm]) || count($seen) > 60) {
                continue;
            }
            $seen[$sm] = true;
            $res = $this->http->get($sm);
            $this->facts['sitemaps'][$sm] = $res->status.($res->redirected() ? ' (redirect → '.$res->finalUrl.')' : '');
            if (! $res->ok() || ! str_contains($res->body, '<loc>')) {
                continue;
            }
            RawArchive::store($res, 'xml');
            preg_match_all('#<loc>\s*([^<\s]+)\s*</loc>#', $res->body, $m);
            $isIndex = str_contains($res->body, '<sitemapindex');
            foreach ($m[1] as $loc) {
                $loc = html_entity_decode($loc);
                if ($isIndex) {
                    $sitemaps[] = $loc;
                } else {
                    $this->record($loc, 'sitemap')?->save();
                    $this->journal->count('sitemap_urls');
                }
            }
        }
        // 4. REST public
        if ($opts['rest'] ?? true) {
            $this->rest($origin);
        }
        // 5. Crawl
        if ($opts['crawl'] ?? true) {
            $this->crawl($opts['limit'] ?? 400, (bool) ($opts['refetch'] ?? false));
        }
        RawArchive::writeJson('reports/discover-facts.json', $this->facts);

        return $this->facts;
    }

    /** Verifică variantele de domeniu și stabilește originea canonică din răspunsuri reale. */
    private function probeDomain(string $base): void
    {
        $host = preg_replace('/^www\./', '', (string) parse_url($base, PHP_URL_HOST));
        $variants = ["https://$host/", "https://www.$host/"];
        $finals = [];
        foreach ($variants as $v) {
            $res = $this->http->get($v, false);
            $this->facts['domain_probe'][$v] = [
                'first_status' => $res->firstStatus(), 'redirect' => $res->firstRedirect(), 'final_url' => $res->finalUrl, 'final_status' => $res->status, 'error' => $res->error,
            ];
            if ($res->ok()) {
                $finals[] = $res->finalUrl;
                if (preg_match('#<link[^>]+rel=["\']canonical["\'][^>]*href=["\']([^"\']+)#i', $res->body, $m)) {
                    $this->facts['domain_probe'][$v]['rel_canonical'] = $m[1];
                }
            }
        }
        $this->facts['domain_probe']["http://$host/"] = ['note' => 'Neverificat din acest mediu (proxy-ul permite doar HTTPS); de verificat la tranziție: http → https 301.'];
        $counts = array_count_values(array_map(fn ($u) => strtolower((string) parse_url($u, PHP_URL_SCHEME).'://'.parse_url($u, PHP_URL_HOST)), $finals));
        arsort($counts);
        $this->facts['canonical_origin'] = array_key_first($counts) ?: rtrim($base, '/');
        $this->facts['canonical_evidence'] = $finals ? 'Stabilit din destinația finală a răspunsurilor 200 și rel=canonical.' : 'Niciun răspuns 200 — se folosește import.base_url (NEVERIFICAT).';
        $this->journal->info('canonical', null, $this->facts['canonical_origin'], $this->facts['domain_probe']);
    }

    private function rest(string $origin): void
    {
        $types = $this->http->get($origin.'/wp-json/wp/v2/types');
        $this->facts['rest']['types_status'] = $types->status;
        $available = [];
        if ($types->ok() && is_array($decoded = json_decode($types->body, true))) {
            foreach ($decoded as $t) {
                if (! empty($t['rest_base'])) {
                    $available[$t['rest_base']] = $t['slug'] ?? $t['rest_base'];
                }
            }
            $this->facts['rest']['types'] = array_keys($available);
        }
        foreach (config('import.rest_types', []) as $base) {
            if ($available && ! isset($available[$base]) && ! in_array($base, ['categories', 'tags'], true)) {
                continue;
            }
            $page = 1;
            $total = 0;
            do {
                $res = $this->http->get($origin."/wp-json/wp/v2/$base?per_page=100&page=$page&_fields=id,link,slug,type,status,modified,parent,title,source_url,mime_type,alt_text,caption,media_details,post,template,count,name,featured_media");
                $rows = $res->ok() ? json_decode($res->body, true) : null;
                if (! is_array($rows) || ! $rows || ! array_is_list($rows)) {
                    $this->facts['rest']['counts'][$base] ??= $res->ok() ? 0 : 'HTTP '.$res->status;
                    break;
                }
                RawArchive::writeJson("raw/rest/$base-$page.json", $rows);
                foreach ($rows as $r) {
                    $total++;
                    if ($base === 'media' && ! empty($r['source_url'])) {
                        $src = $this->recordMedia($r['source_url'], 'rest:media');
                        if ($src) {
                            $src->wp_id = $r['id'] ?? null;
                            $src->wp_type = 'attachment';
                            $src->wp_modified = $r['modified'] ?? null;
                            $src->mergeMeta(array_filter([
                                'alt' => $r['alt_text'] ?? null,
                                'caption' => trim(strip_tags($r['caption']['rendered'] ?? '')) ?: null,
                                'title' => $r['title']['rendered'] ?? null,
                                'mime' => $r['mime_type'] ?? null,
                                'width' => $r['media_details']['width'] ?? null,
                                'height' => $r['media_details']['height'] ?? null,
                                'attached_to' => $r['post'] ?? null,
                                'attachment_page' => $r['link'] ?? null,
                            ], fn ($v) => $v !== null && $v !== ''));
                            $src->save();
                        }

                        continue;
                    }
                    if (empty($r['link'])) {
                        continue;
                    }
                    if (in_array($base, ['categories', 'tags'], true) && (int) ($r['count'] ?? 0) === 0) {
                        continue; // taxonomii goale: fără arhivă publică utilă
                    }
                    $src = $this->record($r['link'], "rest:$base");
                    if ($src) {
                        $src->wp_id = $r['id'] ?? null;
                        $src->wp_type = $r['type'] ?? $base;
                        $src->wp_modified = $r['modified'] ?? null;
                        $src->mergeMeta(array_filter(['wp_parent' => $r['parent'] ?? null, 'wp_title' => html_entity_decode($r['title']['rendered'] ?? ($r['name'] ?? ''), ENT_QUOTES | ENT_HTML5), 'wp_template' => $r['template'] ?? null, 'wp_featured_media' => $r['featured_media'] ?? null]));
                        $src->save();
                    }
                }
                $totalPages = (int) ($res->headers['x-wp-totalpages'] ?? 1);
                $page++;
            } while ($page <= $totalPages && $page <= 30);
            $this->facts['rest']['counts'][$base] = $total ?: ($this->facts['rest']['counts'][$base] ?? 0);
            $this->journal->count('rest_'.$base, $total);
        }
    }

    /** Preia paginile HTML încă nepreluate, le arhivează și urmează linkurile interne + hreflang. */
    private function crawl(int $limit, bool $refetch): void
    {
        $fetcher = new SourceFetcher($this->http, $this->journal);
        $done = 0;
        while ($done < $limit) {
            $q = ImportSource::query()->where('type', 'page')->orderBy('locale', 'desc')->orderBy('id');
            $next = (clone $q)->whereNull('fetched_at')->where('state', 'discovered')->first();
            if (! $next) {
                break;
            }
            $done++;
            $extracted = $fetcher->fetch($next);
            if (! $extracted) {
                continue;
            }
            foreach ($extracted['links'] as $link) {
                if (! $link['internal'] || $link['area'] === 'contact') {
                    continue;
                }
                if (UrlTool::isMedia($link['url'])) {
                    $this->recordMedia($link['url'], 'link:'.$next->path())?->save();
                } else {
                    $via = in_array($link['area'], ['header', 'footer'], true) ? ($link['area'] === 'header' ? 'menu' : 'footer') : 'link:'.mb_substr($next->path(), 0, 80);
                    $this->record($link['url'], $via)?->save();
                }
            }
            foreach ($extracted['seo']['hreflang'] ?? [] as $lang => $href) {
                $abs = UrlTool::absolute($href, $next->url);
                if ($abs && UrlTool::isInternal($abs)) {
                    $this->record($abs, 'hreflang')?->save();
                }
            }
            foreach ($extracted['images'] as $img) {
                if (UrlTool::isInternal($img['url'])) {
                    $this->recordMedia($img['url'], 'page:'.mb_substr($next->path(), 0, 80))?->save();
                }
            }
            foreach (array_merge($extracted['videos'], $extracted['documents']) as $m) {
                if (! empty($m['media_key']) && UrlTool::isInternal($m['url'])) {
                    $this->recordMedia($m['url'], 'page:'.mb_substr($next->path(), 0, 80))?->save();
                }
            }
        }
        $this->journal->count('crawled_pages', $done);
        $this->facts['crawl_remaining'] = ImportSource::where('type', 'page')->whereNull('fetched_at')->where('state', 'discovered')->count();
    }

    public function record(string $url, string $via): ?ImportSource
    {
        $abs = UrlTool::absolute($url, (string) config('import.base_url'));
        if (! $abs || ! UrlTool::isInternal($abs)) {
            return null;
        }
        if (UrlTool::isMedia($abs)) {
            return $this->recordMedia($abs, $via);
        }
        $path = (string) parse_url($abs, PHP_URL_PATH);
        if (preg_match('#^/(wp-admin|wp-login|wp-includes|wp-content|xmlrpc|wp-json|cdn-cgi)#', $path) || preg_match('#\.(css|js|ico|woff2?|ttf|xml|txt|json)$#i', $path)) {
            return null;
        }
        if (! $this->http->allowedByRobots($abs)) {
            $this->journal->count('robots_skipped');

            return null;
        }
        // cheia nu depinde de domeniu: www și non-www sunt aceeași sursă
        $key = UrlTool::sourceKey($abs);
        $canonicalUrl = rtrim($this->facts['canonical_origin'] ?? rtrim((string) config('import.base_url'), '/'), '/').substr($key, 3);
        $src = ImportSource::firstOrNew(['source_key' => $key]);
        if (! $src->exists) {
            $src->fill(['url' => $canonicalUrl, 'type' => 'page', 'locale' => UrlTool::locale($abs), 'state' => 'discovered']);
            $this->journal->count('sources_new');
            if ($reason = self::exceptionFor($canonicalUrl)) {
                $src->state = 'exception';
                $src->exception_reason = $reason;
                $src->meta = ['exception_kind' => 'rule'];
            }
        }

        return $src->addVia($via);
    }

    /** Excepție explicită după regulile din config/import.php (fără a prelua pagina). */
    public static function exceptionFor(string $url): ?string
    {
        $p = parse_url($url) ?: [];
        $target = UrlTool::pathWithoutLocale($url).(isset($p['query']) ? '?'.$p['query'] : '');
        if ($exclusion = OwnerDecisions::exclusion($url)) {
            return $exclusion['reason'];
        }
        foreach (config('import.exceptions', []) as $pattern => $reason) {
            if (preg_match($pattern, $target)) {
                return $reason;
            }
        }
        if (isset($p['query'])) {
            return 'URL cu parametri de interogare — variantă tehnică a unei pagini, nu se migrează separat.';
        }

        return null;
    }

    public function recordMedia(string $url, string $via): ?ImportSource
    {
        $abs = UrlTool::absolute($url, (string) config('import.base_url'));
        if (! $abs) {
            return null;
        }
        $key = UrlTool::mediaKey($abs);
        $src = ImportSource::firstOrNew(['source_key' => $key]);
        if (! $src->exists) {
            $src->fill(['url' => UrlTool::stripSizeSuffix($abs), 'type' => 'media', 'locale' => 'ro', 'state' => 'discovered']);
            $this->journal->count('media_new');
        }

        return $src->addVia($via);
    }

    /** @return array<int,array{id:string,url:string,check:string,price:string}> */
    public function csvRows(): array
    {
        $path = (string) config('import.csv_path');
        if (! is_file($path)) {
            return [];
        }
        $rows = [];
        $fh = fopen($path, 'r');
        $head = fgetcsv($fh, null, ',', '"', '\\');
        while (($r = fgetcsv($fh, null, ',', '"', '\\')) !== false) {
            if (count($r) >= 2 && filter_var($r[1], FILTER_VALIDATE_URL)) {
                $rows[] = ['id' => (string) $r[0], 'url' => $r[1], 'check' => $r[2] ?? '', 'price' => trim($r[3] ?? '')];
            }
        }
        fclose($fh);

        return $rows;
    }
}
