<?php

namespace App\Filament\Pages\Cms;

use App\Domain\Cms\Audit;
use App\Domain\Google\GoogleTags;
use App\Domain\Google\SearchConsole;
use App\Domain\Google\SearchConsoleException;
use App\Domain\Seo\Answers;
use App\Domain\Seo\SeoAudit;
use App\Domain\Seo\Urls;
use App\Filament\Resources\Cms\CatalogItems\CatalogItemResource;
use App\Filament\Resources\Cms\Categories\CategoryResource;
use App\Filament\Resources\Cms\Pages\PageResource;
use App\Filament\Support\Cms;
use App\Models\CatalogItem;
use App\Models\Category;
use App\Support\Settings;
use Database\Seeders\PublicFaqSeeder;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/** „Google și SEO”: ID-urile serviciilor Google, verificarea site-ului, raportul Search Console și paginile cu titluri sau descrieri slabe. */
class GoogleSeo extends Page
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-magnifying-glass';

    protected static string|\UnitEnum|null $navigationGroup = Cms::GROUP;

    protected static ?string $navigationLabel = 'Google și SEO';

    protected static ?string $title = 'Google și SEO';

    protected static ?string $slug = 'cms/google-seo';

    protected static ?int $navigationSort = 90;

    protected string $view = 'filament.cms.google-seo';

    public ?array $data = [];

    /** câmp => cheie de setare */
    private const FIELDS = ['ga4_id' => 'analytics.ga4_id', 'gtm_id' => 'google.gtm_id', 'ads_id' => 'google.ads_id',
        'ads_lead_label' => 'google.ads_lead_label', 'ads_phone_label' => 'google.ads_phone_label'];

    private const VERIFICATION = ['google_verification' => 'google.site_verification', 'bing_verification' => 'bing.site_verification'];

    public static function canAccess(): bool
    {
        return Cms::can('settings.manage');
    }

    public function mount(): void
    {
        Settings::flush();
        $this->form->fill(array_map(fn ($key) => Settings::get($key), self::FIELDS + self::VERIFICATION + ['sc_site' => 'google.sc_site']));
    }

    public function form(Schema $schema): Schema
    {
        $id = fn (string $name, string $label, string $help) => TextInput::make($name)->label($label)->placeholder(GoogleTags::IDS[self::FIELDS[$name]][1])->maxLength(60)
            ->regex(GoogleTags::IDS[self::FIELDS[$name]][0])->validationMessages(['regex' => 'Nu arată ca un cod valid. Exemplu: '.GoogleTags::IDS[self::FIELDS[$name]][1].'.'])
            ->dehydrateStateUsing(fn ($state) => filled($state) ? trim($state) : null)->helperText($help);
        $code = fn (string $name, string $label, string $help) => TextInput::make($name)->label($label)->maxLength(300)->helperText($help)
            ->rule(fn () => function (string $attribute, $value, \Closure $fail) {
                if (filled($value) && GoogleTags::verificationCode($value) === null) {
                    $fail('Lipește eticheta întreagă primită de la Google sau Bing, ori doar codul din ea.');
                }
            });

        return $schema->statePath('data')->columns(1)->components([
            Section::make('Verificarea site-ului')->description('Dovedește că site-ul este al tău. Alege „etichetă HTML” ca metodă de verificare și lipește eticheta aici.')->columns(2)->schema([
                $code('google_verification', 'Google Search Console', 'Poți lipi toată eticheta <meta …>.'),
                $code('bing_verification', 'Bing Webmaster Tools', 'Opțional. Ajută și la apariția în Copilot, care folosește căutarea Bing.'),
            ])->compact(),
            Section::make('Măsurare și publicitate')->description('Pornesc numai pe site-ul publicat și numai pentru vizitatorii care acceptă cookies. Golește un câmp ca să oprești serviciul.')->columns(2)->schema([
                $id('ga4_id', 'Google Analytics', 'Codul de măsurare al fluxului web.'),
                $id('gtm_id', 'Google Tag Manager', 'Opțional. Dacă îl completezi, Analytics și Ads se pornesc numai din Tag Manager, ca să nu fie numărate de două ori.'),
                $id('ads_id', 'Google Ads', 'Codul etichetei Google din contul de publicitate. Bara de cookies va cere acordul și pentru publicitate.'),
                $id('ads_lead_label', 'Conversie: cerere trimisă', 'Partea de după bara oblică din „AW-…/etichetă”.'),
                $id('ads_phone_label', 'Conversie: apăsare pe telefon', 'Partea de după bara oblică din „AW-…/etichetă”.'),
            ])->compact(),
            Section::make('Rapoarte Search Console')->description('Clicuri, afișări și căutări, aduse automat în fiecare dimineață.')->schema([
                TextInput::make('sc_site')->label('Proprietatea din Search Console')->placeholder('https://podreg.ro/')->maxLength(200)
                    ->helperText('Exact ca în Search Console. Pentru o proprietate de domeniu scrie sc-domain:podreg.ro.')
                    ->rule(fn () => function (string $attribute, $value, \Closure $fail) {
                        if (filled($value) && SearchConsole::normalizeSite($value) === null) {
                            $fail('Scrie adresa completă, de exemplu https://podreg.ro/, sau sc-domain:podreg.ro.');
                        }
                    }),
            ])->compact(),
        ]);
    }

    public function save(): void
    {
        abort_unless(static::canAccess(), 403);
        $state = $this->form->getState();
        $new = [];
        foreach (self::FIELDS as $field => $key) {
            $new[$key] = filled($state[$field] ?? null) ? $state[$field] : null;
        }
        foreach (self::VERIFICATION as $field => $key) {
            $new[$key] = GoogleTags::verificationCode($state[$field] ?? null);
        }
        $new['google.sc_site'] = SearchConsole::normalizeSite($state['sc_site'] ?? null);

        $before = $after = [];
        foreach ($new as $key => $value) {
            if (($old = Settings::get($key)) !== $value) {
                [$before[$key], $after[$key]] = [$old, $value];
                Settings::set($key, $value, 'google');
            }
        }
        if (array_key_exists('google.sc_site', $after)) {
            Settings::set('google.sc_report', null, 'google'); // raportul vechi este al altei proprietăți
            Settings::set('google.sc_error', null, 'google');
        }
        if ($after) {
            Audit::log('cms.google.updated', null, $before, $after);
        }
        $this->mount();
        Notification::make()->success()->title('Setări salvate')->send();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('faq')->label('Adaugă întrebările pregătite')->icon('heroicon-o-question-mark-circle')->color('gray')
                ->visible(fn () => Answers::general()->isEmpty())
                ->requiresConfirmation()->modalHeading('Adaugi întrebările generale?')
                ->modalDescription('Zece întrebări cu răspunsuri luate din paginile site-ului apar pe pagina Proces. Le poți edita sau opri din Conținut → Întrebări frecvente.')
                ->action(function () {
                    abort_unless(static::canAccess(), 403);
                    Notification::make()->success()->title(PublicFaqSeeder::load().' întrebări adăugate')->send();
                }),
        ];
    }

    public function connectAction(): Action
    {
        return Action::make('connect')->label(filled(setting('google.sc_credentials')) ? 'Înlocuiește cheia' : 'Conectează Google')->icon('heroicon-o-link')
            ->modalHeading('Conectează Search Console')
            ->modalDescription('Deschide cu Notepad fișierul JSON al contului de serviciu și lipește aici tot conținutul. Cheia se păstrează criptată și nu mai poate fi afișată.')
            ->modalSubmitActionLabel('Conectează')
            ->schema([Textarea::make('key')->label('Conținutul fișierului JSON')->rows(6)->required()->maxLength(6000)->autocomplete(false)])
            ->action(function (array $data, SearchConsole $console) {
                abort_unless(static::canAccess(), 403);
                try {
                    $email = $console->connect($data['key']);
                } catch (SearchConsoleException $e) {
                    Notification::make()->danger()->title('Nu s-a conectat')->body($e->getMessage())->send();

                    return;
                }
                Audit::log('cms.google.search_console_connected', null, null, ['email' => $email]);
                Notification::make()->success()->title('Cheie salvată')->body('Adaugă '.$email.' ca utilizator în Search Console, apoi apasă „Actualizează acum”.')->persistent()->send();
            });
    }

    public function refreshAction(): Action
    {
        return Action::make('refresh')->label('Actualizează acum')->icon('heroicon-o-arrow-path')->color('gray')
            ->visible(fn () => SearchConsole::connected())
            ->action(function (SearchConsole $console) {
                abort_unless(static::canAccess(), 403);
                try {
                    $console->refresh();
                    Notification::make()->success()->title('Raport actualizat')->send();
                } catch (SearchConsoleException $e) {
                    Notification::make()->danger()->title('Raportul nu s-a actualizat')->body($e->getMessage())->persistent()->send();
                }
            });
    }

    public function disconnectAction(): Action
    {
        return Action::make('disconnect')->label('Deconectează')->icon('heroicon-o-x-mark')->color('danger')->link()
            ->visible(fn () => filled(setting('google.sc_credentials')))
            ->requiresConfirmation()->modalDescription('Cheia și raportul se șterg din acest site. În contul Google nu se schimbă nimic.')
            ->action(function (SearchConsole $console) {
                abort_unless(static::canAccess(), 403);
                $console->disconnect();
                Audit::log('cms.google.search_console_disconnected');
                Notification::make()->success()->title('Search Console deconectat')->send();
            });
    }

    protected function getViewData(): array
    {
        return [
            'status' => $this->status(),
            'report' => setting('google.sc_report'),
            'error' => setting('google.sc_error'),
            'email' => SearchConsole::serviceEmail(),
            'audit' => SeoAudit::run(),
            'base' => Urls::base(),
        ];
    }

    public static function editUrl(Model $m): string
    {
        $resource = match (true) {
            $m instanceof CatalogItem => CatalogItemResource::class,
            $m instanceof Category => CategoryResource::class,
            default => PageResource::class,
        };

        return $resource::getUrl('edit', ['record' => $m]);
    }

    /** @return list<array{label:string,state:string,detail:string}> state: ok | off | warn */
    private function status(): array
    {
        $row = fn (string $label, string $state, string $detail) => compact('label', 'state', 'detail');
        $live = app()->environment('production');
        $gtm = GoogleTags::id('google.gtm_id');
        $tag = fn (?string $id) => match (true) {
            $id === null => ['off', $gtm ? 'Se pornește din Tag Manager' : 'Necompletat'],
            $gtm !== null => ['warn', $id.' — ignorat, pentru că este activ Tag Manager'],
            ! $live => ['warn', $id.' — pornește abia pe site-ul publicat'],
            default => ['ok', $id],
        };
        $report = setting('google.sc_report');
        $verified = setting('google.site_verification');

        return [
            $row('Indexare', $live ? 'ok' : 'warn', $live ? 'Site-ul poate fi găsit de Google' : 'Copie de probă: Google este ținut departe intenționat'),
            $row('Harta site-ului', 'ok', Urls::base().'/sitemap.xml'),
            $row('Verificare Google', $verified ? 'ok' : 'off', $verified ? 'Eticheta este în pagini' : 'Necompletată'),
            $row('Search Console', setting('google.sc_error') ? 'warn' : ($report ? 'ok' : 'off'), setting('google.sc_error')['message'] ?? ($report ? 'Raport până la '.Carbon::parse($report['to'])->format('d.m.Y') : 'Neconectat')),
            $row('Analytics', ...$tag(GoogleTags::id('analytics.ga4_id'))),
            $row('Google Ads', ...$tag(GoogleTags::id('google.ads_id'))),
            $row('Tag Manager', $gtm ? ($live ? 'ok' : 'warn') : 'off', $gtm ? $gtm.($live ? '' : ' — pornește abia pe site-ul publicat') : 'Necompletat (opțional)'),
            $row('Profilul firmei pe Google', setting('company.map_url') ? 'ok' : 'off', setting('company.map_url') ? 'Linkul către hartă este completat' : 'Lipsește linkul Google Maps, din „Date firmă și subsol”'),
        ];
    }
}
