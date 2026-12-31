<?php

namespace App\Filament\Pages\Chat;

use App\Domain\Chat\ChatSettings;
use App\Domain\Chat\CostGuard;
use App\Domain\Chat\Knowledge\Indexer;
use App\Domain\Ops\Security\Audit;
use App\Models\Chat\Usage;
use App\Support\Settings;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Gate;

/**
 * „Asistent AI → Setări”: furnizor, ton, excluderi, reguli de escaladare, costuri și limite, retenție.
 * Cheia API NU se introduce aici: se citește doar din fișierul de mediu (ANTHROPIC_API_KEY).
 */
class AssistantSettings extends Page
{
    protected static ?string $slug = 'asistent/setari';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-adjustments-horizontal';

    protected static string|\UnitEnum|null $navigationGroup = 'Asistent AI';

    protected static ?string $navigationLabel = 'Setări, ton și limite';

    protected static ?string $title = 'Asistent AI — setări, ton, escaladare, costuri';

    protected static ?int $navigationSort = 60;

    protected string $view = 'filament.chat.settings';

    public ?array $data = [];

    public static function canAccess(): bool
    {
        return Gate::allows('ai.manage');
    }

    public function mount(): void
    {
        Settings::flush();
        $this->form->fill([
            'enabled' => ChatSettings::enabled(),
            'provider' => ChatSettings::get('provider', 'local'),
            'tone' => ChatSettings::get('tone'),
            'cite_raw_price' => (bool) ChatSettings::get('cite_raw_price', true),
            'exclusion_paths' => ChatSettings::list('exclusions.paths'),
            'exclusion_phrases' => ChatSettings::list('exclusions.phrases'),
            'escalation_phrases' => ChatSettings::list('escalation.phrases'),
            'offer_on_partial' => (bool) ChatSettings::get('escalation.offer_on_partial', true),
            'daily_cost_usd' => ChatSettings::get('limits.daily_cost_usd'),
            'monthly_cost_usd' => ChatSettings::get('limits.monthly_cost_usd'),
            'conversation_cost_usd' => ChatSettings::get('limits.conversation_cost_usd'),
            'messages_per_conversation' => (int) ChatSettings::get('limits.messages_per_conversation', 30),
            'rate_per_minute' => (int) ChatSettings::get('limits.rate_per_minute', 12),
            'retention_days' => (int) ChatSettings::get('retention_days', 90),
        ]);
    }

    public function form(Schema $schema): Schema
    {
        $usd = fn (string $n, string $l) => TextInput::make($n)->label($l)->numeric()->minValue(0)->maxValue(100000)->step('0.01')->suffix('USD')->required();

        return $schema->statePath('data')->columns(1)->components([
            Section::make('Funcționare')->columns(2)->schema([
                Toggle::make('enabled')->label('Asistentul este afișat pe site')->helperText('Oprit: butonul dispare de pe toate paginile; telefonul și formularele rămân neschimbate.'),
                Select::make('provider')->label('Cine formulează răspunsul')->required()->native(false)->options([
                    'local' => 'Local — extrage răspunsul din paginile publicate (fără rețea, fără cost)',
                    'anthropic' => 'Claude (Anthropic) — reformulează din aceleași surse; la orice eroare revine la local',
                ])->helperText($this->keyConfigured()
                    ? 'Cheia API este prezentă în fișierul de mediu. Modelul folosit: '.config('chat.anthropic.model').'.'
                    : 'Cheia API lipsește din fișierul de mediu (ANTHROPIC_API_KEY): cât timp lipsește, se folosește varianta locală.'),
            ]),
            Section::make('Ton')->schema([
                Textarea::make('tone')->label('Indicații de ton pentru furnizorul extern')->rows(3)->maxLength(600)
                    ->placeholder('De ex.: politicos, direct, fără superlative; „tu”, nu „dumneavoastră”.')
                    ->helperText('Se aplică doar formulării. Nu poate schimba regulile de siguranță: prețurile, reducerile, plățile și datele interne rămân în afara asistentului.'),
                Toggle::make('cite_raw_price')->label('Citează prețul neconfirmat exact cum apare pe pagina modelului')
                    ->helperText('Pornit: „Pe pagina modelului apare 44,875 EUR — valoare neconfirmată; prețul se stabilește prin ofertă”. Oprit: spune doar că prețul se stabilește prin ofertă.'),
            ]),
            Section::make('Excluderi')->description('Ce nu intră în indexul asistentului, chiar dacă este publicat. Se aplică la următoarea reindexare (se pornește automat la salvare).')->columns(2)->schema([
                TagsInput::make('exclusion_paths')->label('Pagini excluse (cale)')->placeholder('/termeni-si-conditii/, apoi Enter')
                    ->helperText('Calea paginii, cu bară la început. Un asterisc la final exclude tot ce începe așa: /blog/*'),
                TagsInput::make('exclusion_phrases')->label('Expresii excluse')->placeholder('expresie, apoi Enter')
                    ->helperText('Fragmentele de text care conțin expresia nu sunt indexate.'),
            ]),
            Section::make('Reguli de escaladare')->description('Asistentul propune oricum transferul când vizitatorul cere un om, când nu are sursă și la reclamații. Cererea se creează doar cu acordul explicit al vizitatorului.')->columns(2)->schema([
                TagsInput::make('escalation_phrases')->label('Expresii care duc direct la transfer')->placeholder('de ex. garanție, apoi Enter')
                    ->helperText('Dacă mesajul conține una dintre ele, asistentul nu mai caută un răspuns și propune un coleg.'),
                Toggle::make('offer_on_partial')->label('Propune transferul și la răspunsuri parțiale')
                    ->helperText('Când răspunsul are sursă, dar rămâne ceva de verificat de echipă (preț la ofertă, livrare în altă țară).'),
            ]),
            Section::make('Costuri și limite')->description('Limitele de cost opresc doar furnizorul extern; asistentul continuă cu varianta locală. 0 = fără limită.')->columns(3)->schema([
                $usd('daily_cost_usd', 'Cost maxim pe zi'),
                $usd('monthly_cost_usd', 'Cost maxim pe lună'),
                $usd('conversation_cost_usd', 'Cost maxim pe conversație'),
                TextInput::make('messages_per_conversation')->label('Mesaje pe conversație')->numeric()->integer()->minValue(3)->maxValue(200)->required(),
                TextInput::make('rate_per_minute')->label('Mesaje pe minut (per vizitator)')->numeric()->integer()->minValue(1)->maxValue(120)->required(),
                TextInput::make('retention_days')->label('Păstrarea conversațiilor (zile)')->numeric()->integer()->minValue(1)->maxValue(730)->required()
                    ->helperText('Conversațiile mai vechi sunt șterse automat în fiecare noapte.'),
            ]),
        ]);
    }

    public function save(): void
    {
        abort_unless(static::canAccess(), 403);
        $d = $this->form->getState();
        $before = ['provider' => ChatSettings::get('provider'), 'enabled' => ChatSettings::enabled(), 'paths' => ChatSettings::list('exclusions.paths'), 'phrases' => ChatSettings::list('exclusions.phrases')];
        $list = fn ($v) => array_values(array_unique(array_filter(array_map(fn ($x) => trim((string) $x), (array) $v), fn ($x) => $x !== '')));

        ChatSettings::set('enabled', (bool) $d['enabled']);
        ChatSettings::set('provider', in_array($d['provider'], ['local', 'anthropic'], true) ? $d['provider'] : 'local');
        ChatSettings::set('tone', trim((string) ($d['tone'] ?? '')));
        ChatSettings::set('cite_raw_price', (bool) $d['cite_raw_price']);
        ChatSettings::set('exclusions.paths', $list($d['exclusion_paths'] ?? []));
        ChatSettings::set('exclusions.phrases', $list($d['exclusion_phrases'] ?? []));
        ChatSettings::set('escalation.phrases', $list($d['escalation_phrases'] ?? []));
        ChatSettings::set('escalation.offer_on_partial', (bool) $d['offer_on_partial']);
        foreach (['daily_cost_usd', 'monthly_cost_usd', 'conversation_cost_usd'] as $k) {
            ChatSettings::set('limits.'.$k, (string) round((float) $d[$k], 2));
        }
        ChatSettings::set('limits.messages_per_conversation', (int) $d['messages_per_conversation']);
        ChatSettings::set('limits.rate_per_minute', (int) $d['rate_per_minute']);
        ChatSettings::set('retention_days', (int) $d['retention_days']);
        Settings::flush();

        $after = ['provider' => $d['provider'], 'enabled' => (bool) $d['enabled'], 'paths' => ChatSettings::list('exclusions.paths'), 'phrases' => ChatSettings::list('exclusions.phrases')];
        Audit::log('chat.settings.updated', null, $before, $after);
        $reindexed = '';
        if ($before['paths'] !== $after['paths'] || $before['phrases'] !== $after['phrases']) {
            app(Indexer::class)->rebuild(); // excluderile au efect imediat
            $reindexed = ' Indexul a fost reconstruit cu noile excluderi.';
        }
        Notification::make()->title('Setările asistentului au fost salvate.'.$reindexed)->success()->send();
    }

    public function resetBreaker(): void
    {
        abort_unless(static::canAccess(), 403);
        app(CostGuard::class)->reset();
        Notification::make()->title('Furnizorul extern va fi încercat din nou la următorul mesaj.')->success()->send();
    }

    public function keyConfigured(): bool
    {
        return filled(config('chat.anthropic.api_key'));
    }

    /** @return array{today:array, month:array, breaker:bool, rows:array} */
    public function usage(): array
    {
        $sum = function (string $from) {
            $q = Usage::where('day', '>=', $from)->where('day', '<=', now()->toDateString());

            return ['requests' => (int) (clone $q)->sum('requests'), 'failures' => (int) (clone $q)->sum('failures'),
                'tokens_in' => (int) (clone $q)->sum('tokens_in'), 'tokens_out' => (int) (clone $q)->sum('tokens_out'), 'cost' => (int) (clone $q)->where('provider', '!=', 'local')->sum('cost_micro')];
        };

        return [
            'today' => $sum(now()->toDateString()),
            'month' => $sum(now()->startOfMonth()->toDateString()),
            'breaker' => app(CostGuard::class)->breakerOpen(),
            'rows' => Usage::orderByDesc('day')->orderBy('provider')->limit(21)->get()->all(),
        ];
    }

    public static function usd(int $micro): string
    {
        return number_format($micro / 1_000_000, 2, ',', '.').' USD';
    }
}
