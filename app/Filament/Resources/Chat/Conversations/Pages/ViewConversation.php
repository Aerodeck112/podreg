<?php

namespace App\Filament\Resources\Chat\Conversations\Pages;

use App\Domain\Chat\Safety\PiiMasker;
use App\Domain\Ops\Security\Audit;
use App\Filament\Resources\Chat\Conversations\ConversationResource;
use App\Filament\Resources\Crm\Leads\LeadResource;
use App\Models\Chat\Conversation;
use Filament\Actions\Action;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Illuminate\Support\Facades\Gate;

/** Transcrierea unei conversații. Implicit mascată; „Arată datele” cere confirmare și lasă urmă în jurnalul de audit. */
class ViewConversation extends Page
{
    use InteractsWithRecord;

    protected static string $resource = ConversationResource::class;

    protected string $view = 'filament.chat.conversation';

    public bool $revealed = false;

    public function mount(int|string $record): void
    {
        abort_unless(Gate::allows('ai.manage'), 403);
        $this->record = $this->resolveRecord($record);
    }

    public function getTitle(): string
    {
        return 'Conversația nr. '.$this->getRecord()->getKey();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('reveal')->label('Arată datele de contact')->icon('heroicon-o-eye')->color('gray')
                ->visible(fn () => ! $this->revealed)
                ->requiresConfirmation()->modalHeading('Afișezi datele personale din conversație?')
                ->modalDescription('Numele, telefonul și e-mailul scrise de vizitator vor fi vizibile pe această pagină până la reîncărcare. Accesul se înregistrează în jurnalul de audit.')
                ->modalSubmitActionLabel('Afișează')
                ->action(function () {
                    abort_unless(Gate::allows('ai.manage'), 403);
                    Audit::log('privacy.chat.conversation_revealed', $this->getRecord());
                    $this->revealed = true;
                }),
            Action::make('hide')->label('Maschează din nou')->icon('heroicon-o-eye-slash')->color('gray')
                ->visible(fn () => $this->revealed)->action(fn () => $this->revealed = false),
            Action::make('lead')->label('Deschide cererea')->icon('heroicon-o-arrow-top-right-on-square')
                ->visible(fn () => $this->getRecord()->lead_id !== null && Gate::allows('crm.view') && class_exists(LeadResource::class))
                ->url(function () {
                    try {
                        return LeadResource::getUrl('view', ['record' => $this->getRecord()->lead_id]);
                    } catch (\Throwable) {
                        return LeadResource::getUrl('index');
                    }
                }),
        ];
    }

    /** @return array<int,array{role:string,text:string,at:string,meta:string,sources:array}> */
    public function transcript(): array
    {
        /** @var Conversation $c */
        $c = $this->getRecord();
        $contact = (array) $c->stateGet('contact', []);
        $known = ['nume' => $contact['name'] ?? null, 'localitate' => $contact['location'] ?? null];
        $tz = (string) config('podreg.display_timezone', 'Europe/Bucharest');
        $providers = ['local' => 'din surse publicate', 'anthropic' => 'Claude', 'rules' => 'regulă'];

        return $c->messages()->orderBy('id')->get()->map(function ($m) use ($known, $tz, $providers) {
            $meta = [];
            if ($m->role === 'assistant') {
                $meta[] = $providers[$m->provider] ?? (string) $m->provider;
                if (! $m->answered) {
                    $meta[] = 'fără răspuns';
                }
                foreach ((array) $m->flags as $flag) {
                    $meta[] = $flag;
                }
            } elseif ($m->intent) {
                $meta[] = 'intenție: '.$m->intent;
            }

            return [
                'role' => (string) $m->role,
                'text' => $this->revealed ? (string) $m->body : PiiMasker::maskKnown((string) $m->body, $known),
                'at' => $m->created_at?->timezone($tz)->format('d.m.Y H:i:s') ?? '',
                'meta' => implode(' · ', $meta),
                'sources' => (array) $m->sources,
            ];
        })->all();
    }

    /** @return array<string,string> */
    public function summary(): array
    {
        /** @var Conversation $c */
        $c = $this->getRecord();
        $contact = array_filter((array) $c->stateGet('contact', []), fn ($v) => filled($v));
        $labels = ['name' => 'nume', 'phone' => 'telefon', 'email' => 'e-mail', 'location' => 'localitate', 'country' => 'țară', 'channel' => 'canal preferat'];
        $given = [];
        foreach ($contact as $k => $v) {
            $given[] = ($labels[$k] ?? $k).($this->revealed ? ': '.$v : '');
        }

        return [
            'Limbă' => strtoupper((string) $c->locale),
            'Pagina de pornire' => (string) ($c->page_path ?: '—'),
            'Model în context' => (string) ($c->item?->t('title', 'ro') ?: '—'),
            'Date oferite de vizitator' => $given ? implode(', ', $given) : 'niciuna',
            'Cerere creată' => $c->lead ? (string) $c->lead->reference : 'nu',
            'Tokeni (intrare / ieșire)' => number_format((int) $c->tokens_in, 0, ',', '.').' / '.number_format((int) $c->tokens_out, 0, ',', '.'),
            'Cost estimat' => number_format(((int) $c->cost_micro) / 1_000_000, 4, ',', '.').' USD',
        ];
    }
}
