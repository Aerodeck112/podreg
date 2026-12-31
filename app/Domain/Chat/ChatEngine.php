<?php

namespace App\Domain\Chat;

use App\Domain\Chat\Knowledge\Search;
use App\Domain\Chat\Knowledge\Tokenizer;
use App\Domain\Chat\Providers\AnthropicProvider;
use App\Domain\Chat\Providers\LocalFaqProvider;
use App\Domain\Chat\Providers\ProviderException;
use App\Domain\Chat\Providers\ProviderReply;
use App\Domain\Chat\Providers\ProviderRequest;
use App\Domain\Chat\Safety\Intent;
use App\Domain\Chat\Safety\OutputFilter;
use App\Domain\Chat\Safety\PiiMasker;
use App\Domain\Seo\Resolver;
use App\Models\CatalogItem;
use App\Models\Chat\Conversation;
use App\Models\Chat\Message;
use App\Models\Chat\Unanswered;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Orchestrarea unei replici:
 *   1. reține datele de contact spuse (nu le mai cere);  2. transfer / subiecte interzise (reguli, fără model);
 *   3. caută în indexul local + fapte de pe server;       4. furnizor extern (dacă e permis) cu fallback local;
 *   5. filtru de ieșire;                                   6. fără sursă ⇒ mesaj onest + ce trebuie verificat + ofertă de transfer.
 */
class ChatEngine
{
    public function __construct(
        private Search $search,
        private PublicFacts $facts,
        private Handoff $handoff,
        private CostGuard $guard,
        private LocalFaqProvider $local,
        private AnthropicProvider $external,
        private Resolver $resolver,
    ) {}

    /** @return array{0:Conversation,1:string} conversația și tokenul în clar (doar la creare; altfel cel primit) */
    public function conversation(?string $token, string $locale, ?string $pagePath): array
    {
        $locale = array_key_exists($locale, (array) config('podreg.locales')) ? $locale : 'ro';
        $c = $token && strlen($token) >= 32 ? Conversation::where('token_hash', hash('sha256', $token))->first() : null;
        if (! $c) {
            $token = Str::random(48);
            $c = new Conversation(['token_hash' => hash('sha256', $token), 'locale' => $locale, 'state' => []]);
        }
        if ($pagePath !== null && $pagePath !== $c->page_path) {
            $c->page_path = mb_substr($pagePath, 0, 600);
            $entity = $this->resolvePath($pagePath, $c->locale);
            if ($entity instanceof CatalogItem) {
                $c->catalog_item_id = $entity->id; // contextul modelului: pagina curentă
            } elseif (! $c->exists) {
                $c->catalog_item_id = null;
            }
        }
        $c->last_activity_at = now();
        $c->save();

        return [$c, (string) $token];
    }

    /**
     * @param  array<string,?string>  $fields  câmpuri din mini-formularul de transfer (nume, telefon, e-mail)
     * @return array{text:string, sources:array, answered:bool, handoff:?array, handoff_open:?array, lead_reference:?string, intent:?string, provider:string}
     */
    public function handle(Conversation $c, string $text, ?string $action = null, array $fields = []): array
    {
        $text = trim(mb_substr($text, 0, (int) ChatSettings::get('limits.message_chars', 1000)));
        $locale = $c->locale;
        $found = $text !== '' ? ContactExtractor::extract($text) : [];
        $this->remember($c, $found);
        $detected = Intent::detect($text);
        if ($detected['intent'] === null && $this->escalationPhrase($text)) {
            $detected['intent'] = 'human'; // regulă de escaladare definită din panou
        }
        $stage = $c->stateGet('handoff.stage');
        $user = null;
        if ($text !== '') {
            $user = $c->messages()->create(['role' => 'user', 'body' => $text, 'intent' => $detected['intent']]);
            $c->user_messages++;
        }

        $reply = match (true) {
            $action === 'handoff_submit' => $this->submitForm($c, $fields),
            $action === 'handoff_cancel' || (in_array($stage, ['offered', 'collecting'], true) && $detected['no'] && $detected['intent'] === null) => $this->cancel($c),
            $text === '' => $this->say($c, 'empty'),
            $c->user_messages > (int) ChatSettings::get('limits.messages_per_conversation', 30) => $this->offer($c, 'limit', $this->t($locale, 'limit.conversation')),
            in_array($detected['intent'], Intent::FORBIDDEN, true) => $this->forbidden($c, $detected['intent']),
            in_array($detected['intent'], ['human', 'complaint'], true) => $this->offer($c, $detected['intent'], $this->t($locale, 'handoff.'.$detected['intent'], $this->contactLine($locale))),
            $stage === 'offered' && ($detected['yes'] || isset($found['phone']) || isset($found['email'])) => $this->consent($c),
            $stage === 'collecting' && ($found !== [] || $this->takeBareName($c, $text)) => $this->collect($c),
            default => $this->answer($c, $text, $detected['topics']),
        };

        $reply += ['sources' => [], 'answered' => true, 'handoff' => null, 'lead_reference' => null, 'provider' => 'rules', 'flags' => [], 'tokens' => [0, 0, 0]];
        $reply['intent'] = $detected['intent'];
        // oferta de transfer făcută mai devreme rămâne disponibilă lângă un răspuns normal, fără să-l înlocuiască (QA M4)
        $open = $c->stateGet('handoff.stage');
        $reply['handoff_open'] = $reply['handoff'] === null && ! $c->lead_id && in_array($open, ['offered', 'collecting'], true)
            ? ['stage' => $open, 'fields' => $this->handoff->missing($c)] : null;
        if ($user) {
            $user->forceFill(['answered' => $reply['answered']])->save();
        }
        $c->messages()->create([
            'role' => 'assistant', 'body' => $reply['text'], 'provider' => $reply['provider'], 'answered' => $reply['answered'],
            'sources' => $reply['sources'] ?: null, 'flags' => $reply['flags'] ?: null,
            'tokens_in' => $reply['tokens'][0], 'tokens_out' => $reply['tokens'][1], 'cost_micro' => $reply['tokens'][2],
        ]);
        $c->tokens_in += $reply['tokens'][0];
        $c->tokens_out += $reply['tokens'][1];
        $c->cost_micro += $reply['tokens'][2];
        $c->last_activity_at = now();
        $c->save();
        unset($reply['tokens'], $reply['flags']);

        return $reply;
    }

    // ---- răspuns din conținut -------------------------------------------------------------------

    private function answer(Conversation $c, string $text, array $topics): array
    {
        $locale = $c->locale;
        $item = $c->catalog_item_id ? CatalogItem::find($c->catalog_item_id) : null;
        if ($item && ! $item->isPublishedIn($locale)) {
            $item = null;
        }

        // produse care nu se amestecă (Tiny House 22 m² ≠ Tiny House 23 / Caransebeș)
        $excludeTitle = null;
        $hidden = false;
        $compare = in_array('compare', $topics, true);
        foreach ((array) config('chat.distinct_products', []) as $rule) {
            $mentioned = (bool) preg_match($rule['pattern'], $text);
            if ($mentioned) {
                $c->statePut('topic', $rule['key']);
            }
            if ($mentioned || ($compare && $c->stateGet('topic') === $rule['key'])) {
                $hidden = $rule['key'] === 'tiny22' && ! $this->facts->tiny22Visible($locale);
                $excludeTitle = $compare ? null : $rule['excludes_title'];
                if ($hidden || ! $compare) {
                    $item = $hidden ? null : $item; // contextul altui model nu se aplică unei întrebări despre produsul nepublicat
                }
            }
        }

        $found = $this->search->find(ContactExtractor::strip($text), $locale, $item?->id, (int) config('chat.limits.chunks', 4), ['exclude_title' => $excludeTitle]);
        $good = array_values(array_filter($found['hits'], fn ($h) => $h['score'] >= (float) config('chat.search.min_score') && $h['coverage'] >= (float) config('chat.search.min_coverage')));
        $chunks = array_map(fn ($h) => $h['chunk'], $good);

        if ($hidden && $compare) {
            // nu comparăm cu un produs fără fișă publicată; arătăm doar ce este publicat
            $c->statePut('handoff.needs', [$this->t($locale, 'needs.tiny22')]);
            $src = $this->sources(array_slice(array_map(fn ($h) => $h['chunk'], $found['hits']), 0, 1));
            $this->unanswered($c, $text, 'unpublished');

            return $this->offer($c, 'needs_check', $this->t($locale, $src ? 'compare.unpublished_with' : 'compare.unpublished', ['title' => $src[0]['title'] ?? '']), $src, false);
        }

        $factTopics = array_values(array_intersect($topics, ['price', 'availability', 'delivery']));
        $factItem = $hidden ? null : ($item ?? ($chunks && $chunks[0]->catalog_item_id && $factTopics ? CatalogItem::find($chunks[0]->catalog_item_id) : null));
        $country = ContactExtractor::country($text) ?? ($factTopics ? $c->stateGet('contact.country') : null);
        $facts = $factTopics ? $this->facts->for($factItem, $factTopics, $country, $locale) : ['lines' => [], 'needs' => [], 'title' => null, 'url' => null];
        if ($hidden) {
            array_unshift($facts['needs'], $this->t($locale, 'needs.tiny22'));
        }

        // faptele despre modelul din context nu răspund la o întrebare despre altceva (subiect absent din tot conținutul)
        $unknown = array_diff($found['unknown'], ContactExtractor::countryTerms($locale));
        if ($chunks === [] && ($facts['lines'] === [] || $unknown !== [])) {
            return $this->noAnswer($c, $text, $facts['needs'] ?: [$this->t($locale, 'needs.'.($factTopics[0] ?? 'generic'))], $hidden ? 'unpublished' : 'no_source');
        }

        $request = new ProviderRequest(
            $locale, PiiMasker::mask($text), $this->history($c), $chunks, $facts['lines'], $facts['needs'], $found['terms'],
            $item?->t('title', $locale), ChatSettings::get('tone'),
        );
        [$reply, $flags, $tokens] = $this->generate($c, $request);
        if (! $reply->answered) {
            return ['flags' => $flags, 'tokens' => $tokens] + $this->noAnswer($c, $text, $facts['needs'] ?: [$this->t($locale, 'needs.generic')], 'no_source');
        }

        $used = array_values(array_filter($chunks, fn ($ch) => in_array($ch->id, $reply->usedChunkIds, true)));
        $sources = $this->sources($used);
        if ($facts['lines'] && $facts['url'] && ! in_array($facts['url'], array_column($sources, 'url'), true)) {
            array_unshift($sources, ['title' => (string) $facts['title'], 'url' => $facts['url']]);
        }
        $c->unanswered = 0;
        $out = ['text' => $reply->text, 'sources' => array_slice($sources, 0, 3), 'answered' => true, 'provider' => $reply->provider, 'flags' => $flags, 'tokens' => $tokens];
        if (($facts['needs'] || $reply->suggestHandoff) && ChatSettings::get('escalation.offer_on_partial', true)) {
            // informație parțială: spunem ce rămâne de verificat și propunem transferul
            $c->statePut('handoff.needs', $facts['needs']);
            $offer = $this->offer($c, 'needs_check', '');
            $tail = $facts['needs'] ? $this->t($locale, 'no_answer.verify', ['needs' => implode('; ', $facts['needs'])]).' ' : '';
            $out['text'] = trim($out['text'].' '.$tail.$offer['text']);
            $out['handoff'] = $offer['handoff'];
        }

        return $out;
    }

    /** @return array{0:ProviderReply,1:string[],2:int[]} */
    private function generate(Conversation $c, ProviderRequest $request): array
    {
        $flags = [];
        $tokens = [0, 0, 0];
        $blocked = $this->guard->externalBlockedReason($c);
        if ($blocked === null) {
            try {
                $reply = $this->external->reply($request);
                $cost = $this->guard->cost((string) $reply->model, $reply->tokensIn, $reply->tokensOut);
                $tokens = [$reply->tokensIn, $reply->tokensOut, $cost];
                $allowed = array_merge($request->facts, array_map(fn ($ch) => $ch->title.' '.$ch->body, $request->chunks));
                $secrets = array_filter(explode("\n", $this->external->system($request)), fn ($l) => mb_strlen($l) >= 60);
                $violation = OutputFilter::violation($reply->text, $allowed, $secrets);
                $this->guard->record('anthropic', $reply->tokensIn, $reply->tokensOut, $cost, false);
                $this->guard->success();
                if ($violation === null) {
                    return [$reply, $flags, $tokens];
                }
                $flags[] = 'filtered:'.$violation;
                Log::notice('chat.filter: răspuns extern blocat', ['reason' => $violation, 'conversation' => $c->id]);
            } catch (ProviderException $e) {
                $cost = $this->guard->cost($this->external->model(), $e->tokensIn, $e->tokensOut);
                $tokens = [$e->tokensIn, $e->tokensOut, $cost];
                $this->guard->record('anthropic', $e->tokensIn, $e->tokensOut, $cost, true);
                $this->guard->failure();
                $flags[] = 'fallback:'.$e->getMessage();
            } catch (\Throwable $e) {
                $this->guard->record('anthropic', 0, 0, 0, true);
                $this->guard->failure();
                $flags[] = 'fallback:error';
                Log::warning('chat.provider: '.$e->getMessage());
            }
        } elseif (! in_array($blocked, ['provider_local', 'no_key'], true)) {
            $flags[] = 'local:'.$blocked; // limită de cost sau întrerupător deschis
        }
        $reply = $this->local->reply($request);
        $this->guard->record('local', 0, 0, 0, false);
        if ($reply->answered && OutputFilter::violation($reply->text, array_merge($request->facts, array_map(fn ($ch) => $ch->title.' '.$ch->body, $request->chunks))) !== null) {
            $reply = new ProviderReply('', false); // nici conținutul publicat nu trece dacă arată ca o promisiune interzisă
            $flags[] = 'filtered:local';
        }

        return [$reply, $flags, $tokens];
    }

    private function noAnswer(Conversation $c, string $text, array $needs, string $reason): array
    {
        $locale = $c->locale;
        $c->unanswered++;
        $c->statePut('handoff.needs', $needs);
        $this->unanswered($c, $text, $reason);
        $body = $this->t($locale, 'no_answer.intro').' '.$this->t($locale, 'no_answer.verify', ['needs' => implode('; ', $needs)]);

        return $this->offer($c, 'no_answer', $body, [], false);
    }

    private function forbidden(Conversation $c, string $intent): array
    {
        return ['answered' => false, 'flags' => ['forbidden:'.$intent]] + $this->offer($c, 'forbidden', $this->t($c->locale, 'refuse.'.$intent), [], false);
    }

    // ---- transfer la echipă ---------------------------------------------------------------------

    /** Propune transferul (fără a crea nimic). Dacă cererea există deja, o amintește. */
    /** Expresii din „Reguli de escaladare”: dacă apar în mesaj, asistentul propune direct transferul către echipă. */
    private function escalationPhrase(string $text): bool
    {
        $haystack = ' '.Tokenizer::normalize($text).' ';
        foreach (ChatSettings::list('escalation.phrases') as $phrase) {
            $needle = Tokenizer::normalize($phrase);
            if ($needle !== '' && str_contains($haystack, ' '.$needle.' ')) {
                return true;
            }
        }

        return false;
    }

    private function offer(Conversation $c, string $reason, string $lead, array $sources = [], bool $answered = true): array
    {
        $locale = $c->locale;
        if ($c->lead_id && $c->lead) {
            return ['text' => trim($lead.' '.$this->t($locale, 'handoff.already', ['reference' => $c->lead->reference] + $this->contactLine($locale))), 'sources' => $sources, 'answered' => $answered, 'lead_reference' => $c->lead->reference];
        }
        if ($c->stateGet('handoff.stage') !== 'collecting') {
            $c->statePut('handoff.stage', 'offered');
        }
        $c->statePut('handoff.reason', $c->stateGet('handoff.reason') === 'human' ? 'human' : $reason);
        $missing = $this->handoff->missing($c);
        $ask = $missing === []
            ? $this->t($locale, 'handoff.offer_known')
            : $this->t($locale, 'handoff.offer', ['fields' => $this->fieldList($locale, $missing)]).$this->knownNote($c);

        return ['text' => trim($lead.' '.$ask), 'sources' => $sources, 'answered' => $answered, 'handoff' => ['stage' => 'offered', 'fields' => $missing]];
    }

    private function consent(Conversation $c): array
    {
        $c->statePut('handoff.consent', true)->statePut('handoff.stage', 'collecting');

        return $this->collect($c);
    }

    private function collect(Conversation $c): array
    {
        $locale = $c->locale;
        $missing = $this->handoff->missing($c);
        if ($missing !== []) {
            return ['text' => $this->t($locale, 'handoff.ask', ['fields' => $this->fieldList($locale, $missing)]).$this->knownNote($c), 'handoff' => ['stage' => 'collecting', 'fields' => $missing]];
        }
        if ($c->stateGet('handoff.consent') !== true) {
            return $this->offer($c, (string) $c->stateGet('handoff.reason', 'human'), '');
        }
        $lead = $this->handoff->create($c);

        return ['text' => $this->t($locale, 'handoff.done', ['reference' => $lead->reference] + $this->contactLine($locale)), 'lead_reference' => $lead->reference, 'handoff' => ['stage' => 'done', 'fields' => []]];
    }

    private function submitForm(Conversation $c, array $fields): array
    {
        $clean = [];
        foreach (['name' => 120, 'phone' => 40, 'email' => 190] as $k => $max) {
            $v = trim(strip_tags((string) ($fields[$k] ?? '')));
            if ($v !== '') {
                $clean[$k] = mb_substr($v, 0, $max);
            }
        }
        if (isset($clean['email']) && ! filter_var($clean['email'], FILTER_VALIDATE_EMAIL)) {
            unset($clean['email']);
        }
        if (isset($clean['phone']) && strlen(preg_replace('/\D+/', '', $clean['phone'])) < 9) {
            unset($clean['phone']);
        }
        $this->remember($c, $clean, true);
        if (($fields['consent'] ?? null) !== true) {
            return $this->offer($c, (string) $c->stateGet('handoff.reason', 'human'), '');
        }

        return $this->consent($c);
    }

    private function cancel(Conversation $c): array
    {
        $c->statePut('handoff.stage', null)->statePut('handoff.consent', false);

        return ['text' => $this->t($c->locale, 'handoff.declined', $this->contactLine($c->locale))];
    }

    private function takeBareName(Conversation $c, string $text): bool
    {
        if (filled($c->stateGet('contact.name')) || ! ($name = ContactExtractor::bareName($text))) {
            return false;
        }
        $this->remember($c, ['name' => $name]);

        return true;
    }

    /** Datele spuse o dată rămân în starea (criptată) a conversației. */
    private function remember(Conversation $c, array $found, bool $overwrite = false): void
    {
        foreach ($found as $k => $v) {
            if (filled($v) && ($overwrite || blank($c->stateGet('contact.'.$k)) || in_array($k, ['phone', 'email', 'channel'], true))) {
                $c->statePut('contact.'.$k, $v);
            }
        }
    }

    private function knownNote(Conversation $c): string
    {
        $labels = array_values(array_intersect($this->handoff->known($c), ['name', 'phone', 'email', 'location']));

        return $labels ? ' '.$this->t($c->locale, 'handoff.have', ['fields' => $this->fieldList($c->locale, $labels)]) : '';
    }

    private function fieldList(string $locale, array $fields): string
    {
        return implode($this->t($locale, 'fields.and'), array_map(fn ($f) => $this->t($locale, 'fields.'.$f), $fields));
    }

    // ---- utilitare ------------------------------------------------------------------------------

    private function say(Conversation $c, string $key): array
    {
        return ['text' => $this->t($c->locale, $key)];
    }

    /** @return array<int,array{title:string,url:?string}> */
    private function sources(array $chunks): array
    {
        $out = [];
        foreach ($chunks as $ch) {
            $key = $ch->url ?? 'faq:'.$ch->source_id;
            $out[$key] ??= ['title' => $ch->url ? $ch->title : trans('chat.source.approved', [], $ch->locale), 'url' => $ch->url];
        }

        return array_values($out);
    }

    /** @return array<int,array{role:string,text:string}> ultimele replici, mascate, pentru furnizorul extern */
    private function history(Conversation $c): array
    {
        $turns = (int) config('chat.limits.history_turns', 6);
        $rows = $c->messages()->latest('id')->limit($turns + 1)->get()->reverse()->values();
        $rows->pop(); // mesajul curent pleacă separat, în blocul de date

        return $rows->map(fn (Message $m) => ['role' => $m->role, 'text' => mb_substr(PiiMasker::maskKnown((string) $m->body, $this->piiLabels($c)), 0, 600)])->all();
    }

    private function piiLabels(Conversation $c): array
    {
        $k = (array) $c->stateGet('contact', []);

        return ['nume' => $k['name'] ?? null];
    }

    private function unanswered(Conversation $c, string $text, string $reason): void
    {
        $q = mb_substr(PiiMasker::maskKnown($text, $this->piiLabels($c)), 0, 500);
        $hash = sha1($c->locale.'|'.implode(' ', Tokenizer::tokens($q, $c->locale)));
        $row = Unanswered::firstOrNew(['locale' => $c->locale, 'hash' => $hash]);
        $row->fill(['question' => $q, 'catalog_item_id' => $c->catalog_item_id, 'reason' => $reason, 'times' => $row->exists ? $row->times + 1 : 1, 'last_asked_at' => now(), 'resolved_at' => null])->save();
    }

    private function contactLine(string $locale): array
    {
        return ['phone' => (string) config('podreg.company.phone_display')];
    }

    private function t(string $locale, string $key, array $replace = []): string
    {
        return (string) trans('chat.'.$key, $replace, $locale);
    }

    private function resolvePath(string $path, string $locale): ?object
    {
        try {
            $path = '/'.trim((string) parse_url($path, PHP_URL_PATH), '/');
            $prefix = (string) config("podreg.locales.{$locale}.prefix", '');
            if ($prefix !== '' && ($path === '/'.$prefix || str_starts_with($path, '/'.$prefix.'/'))) {
                $path = substr($path, strlen($prefix) + 1);
            }

            return $this->resolver->resolve($path, $locale);
        } catch (\Throwable) {
            return null;
        }
    }
}
