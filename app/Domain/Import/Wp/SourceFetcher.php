<?php

namespace App\Domain\Import\Wp;

use App\Domain\Import\Http\PoliteClient;
use App\Domain\Import\Models\ImportSource;
use App\Domain\Import\Support\ImportJournal;
use App\Domain\Import\Support\RawArchive;
use App\Domain\Import\Support\UrlTool;

/** Preia o sursă HTML, arhivează originalul integral și salvează extragerea semantică (JSON). */
class SourceFetcher
{
    public function __construct(private PoliteClient $http, private ImportJournal $journal) {}

    /** @return array<string,mixed>|null extragerea (null dacă sursa nu e o pagină HTML utilizabilă) */
    public function fetch(ImportSource $src): ?array
    {
        $res = $this->http->get($src->url);
        $src->fetched_at = now();
        $src->http_status = $res->firstStatus() ?: null;
        $src->content_type = $res->contentType() ?: null;
        $src->redirect_to = $res->firstRedirect();
        $this->journal->count('fetched');
        if ($res->error === 'robots_disallow') {
            $this->exception($src, 'Blocat de robots.txt — necesită exportul proprietarului.');

            return null;
        }
        if ($res->error) {
            $src->state = 'error';
            $src->exception_reason = mb_substr('Eroare de rețea: '.$res->error, 0, 250);
            $src->save();
            $this->journal->error('fetch_error', $src->source_key, $res->error);

            return null;
        }
        if ($res->redirected()) {
            // redirect către altă cale: sursa devine alias; ținta se înregistrează separat
            $targetKey = UrlTool::sourceKey($res->finalUrl);
            if ($targetKey !== $src->source_key) {
                $src->mergeMeta(['redirect_chain' => $res->chain, 'redirect_final' => $res->finalUrl, 'redirect_final_status' => $res->status]);
                $this->exception($src, 'Redirect '.$res->firstStatus().' → '.$res->finalUrl.' (HTTP final '.$res->status.')', 'redirect');
                if (UrlTool::isInternal($res->finalUrl) && ! UrlTool::isAsset($res->finalUrl)) {
                    $target = ImportSource::firstOrNew(['source_key' => $targetKey]);
                    if (! $target->exists) {
                        $target->fill(['url' => $res->finalUrl, 'type' => 'page', 'locale' => UrlTool::locale($res->finalUrl), 'state' => 'discovered']);
                    }
                    $target->addVia('redirect:'.mb_substr($src->path(), 0, 80))->save();
                }

                return null;
            }
        }
        if (! $res->ok()) {
            $challenge = ChallengeDetector::detect($res->body, $res->status);
            $this->exception($src, $challenge ? $challenge.' — necesită exportul proprietarului.' : 'HTTP '.$res->status.' pe site-ul vechi (link rupt / pagină inexistentă).', $challenge ? 'challenge' : 'http_error');

            return null;
        }
        if (! $res->isHtml()) {
            $this->exception($src, 'Răspuns non-HTML ('.$res->contentType().').', 'not_html');

            return null;
        }
        $stored = RawArchive::store($res);
        $src->raw_path = $stored['path'];
        $src->content_hash = $stored['sha256'];

        return $this->extractStored($src, $res->body);
    }

    /** Extrage din HTML-ul arhivat (fără rețea). */
    public function extractStored(ImportSource $src, ?string $html = null): ?array
    {
        $html ??= RawArchive::read($src->raw_path);
        if ($html === null) {
            return null;
        }
        $extracted = (new PageExtractor)->extract($html, $src->url);
        if ($extracted['is_challenge']) {
            $this->exception($src, $extracted['challenge_reason'].' — nu se importă ca pagină; necesită exportul proprietarului.', 'challenge');

            return null;
        }
        $src->canonical = $extracted['seo']['canonical'] ? mb_substr($extracted['seo']['canonical'], 0, 1000) : null;
        $src->extract_hash = $extracted['extract_hash'];
        $src->wp_id ??= $extracted['wp_id'];
        if ($src->state === 'discovered' || $src->state === 'error') {
            $src->state = 'fetched';
            $src->exception_reason = null;
        }
        $src->mergeMeta(['title' => $extracted['title'], 'h1_count' => count($extracted['h1']), 'builder' => $extracted['builder'], 'images' => count($extracted['images']), 'html_lang' => $extracted['html_lang']]);
        $src->save();
        RawArchive::writeJson(RawArchive::extractPath($src->url), $extracted);

        return $extracted;
    }

    private function exception(ImportSource $src, string $reason, string $kind = 'exception'): void
    {
        $src->state = 'exception';
        $src->exception_reason = mb_substr($reason, 0, 250);
        $src->mergeMeta(['exception_kind' => $kind]);
        $src->save();
        $this->journal->warn($kind === 'redirect' ? 'redirect' : 'exception', $src->source_key, $reason);
        $this->journal->count('exceptions');
    }
}
