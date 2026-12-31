<?php

namespace App\Domain\Chat;

use App\Domain\Crm\LeadIntake;
use App\Domain\Crm\LeadSubmission;
use App\Domain\Seo\Urls;
use App\Models\Chat\Conversation;
use App\Models\Lead;

/**
 * Transferul la echipă: cu acord explicit, creează cererea prin LeadIntake (sursa „chat”, apel dorit).
 * Datele spuse deja în conversație nu se mai cer; cheia de idempotency este pe conversație + intenție.
 */
class Handoff
{
    public function __construct(private LeadIntake $intake) {}

    /** @return string[] câmpurile care mai lipsesc: name | contact */
    public function missing(Conversation $c): array
    {
        $k = (array) $c->stateGet('contact', []);
        $missing = [];
        if (blank($k['name'] ?? null)) {
            $missing[] = 'name';
        }
        if (blank($k['phone'] ?? null) && blank($k['email'] ?? null)) {
            $missing[] = 'contact';
        }

        return $missing;
    }

    /** @return string[] ce avem deja (etichete, fără valori) */
    public function known(Conversation $c): array
    {
        return array_keys(array_filter((array) $c->stateGet('contact', []), fn ($v) => filled($v)));
    }

    public function create(Conversation $c): Lead
    {
        abort_unless($c->stateGet('handoff.consent') === true && $this->missing($c) === [], 422);
        $k = (array) $c->stateGet('contact', []);
        $channel = in_array($k['channel'] ?? null, ContactExtractor::CHANNELS, true) ? $k['channel'] : (filled($k['phone'] ?? null) ? 'phone' : 'email');

        $lead = $this->intake->submit(new LeadSubmission(
            source: 'chat',
            name: (string) $k['name'],
            email: $k['email'] ?? null,
            phone: $k['phone'] ?? null,
            preferredChannel: $channel,
            location: $k['location'] ?? null,
            country: $k['country'] ?? null,
            message: $this->summary($c),
            catalogItemId: $c->catalog_item_id,
            wantsCall: true,
            locale: $c->locale,
            pageUrl: $c->page_path ? Urls::base().'/'.ltrim($c->page_path, '/') : null,
            privacyAcknowledged: true,
            idempotencyKey: 'chat:'.$c->id.':handoff',
        ));
        $c->lead_id = $lead->id;
        $c->escalated_at = now();
        $c->statePut('handoff.stage', 'done');
        $c->save();

        return $lead;
    }

    /** Rezumat scurt pentru CRM: motivul transferului și ultimele întrebări, fără date care nu au fost spuse. */
    public function summary(Conversation $c): string
    {
        $reasons = ['human' => 'a cerut să vorbească cu cineva', 'complaint' => 'nemulțumire — de preluat cu prioritate', 'no_answer' => 'asistentul nu a avut un răspuns cu sursă',
            'forbidden' => 'subiect pe care asistentul nu îl tratează (plăți, reduceri, date interne)', 'limit' => 'limita conversației a fost atinsă', 'needs_check' => 'informație de verificat de echipă'];
        $reason = $reasons[$c->stateGet('handoff.reason')] ?? 'transfer cerut din conversație';
        $questions = $c->messages()->where('role', 'user')->latest('id')->limit(4)->get()->reverse()
            ->map(fn ($m) => '— '.mb_substr(trim(preg_replace('/\s+/u', ' ', (string) $m->body) ?? ''), 0, 280))->all();
        $lines = ['Transfer din asistentul de pe site: '.$reason.'.'];
        if ($title = $c->item?->t('title', 'ro')) {
            $lines[] = 'Model în discuție: '.$title.'.';
        }
        if ($questions) {
            $lines[] = 'Ultimele mesaje ale vizitatorului:';
            array_push($lines, ...$questions);
        }
        if ($needs = (array) $c->stateGet('handoff.needs', [])) {
            $lines[] = 'De verificat: '.implode('; ', $needs).'.';
        }
        $lines[] = 'Limba conversației: '.$c->locale.'. Acord pentru contactare dat în conversație.';

        return mb_substr(implode("\n", $lines), 0, 4000);
    }
}
