<?php

namespace App\Filament\Pages\Crm;

use App\Domain\Offers\MoneyInput;
use App\Domain\Offers\OfferEditor;
use App\Filament\Resources\Crm\Support\Crm;
use App\Http\Controllers\Crm\LegacyApiController;
use App\Models\AuditLog;
use App\Support\Settings;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Gate;

/** „Setări CRM”: assignment, notifications, thresholds, supplier data for documents, study fee, legacy API token. */
class CrmSettings extends Page
{
    protected static ?string $slug = 'crm/setari';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-adjustments-horizontal';

    protected static string|\UnitEnum|null $navigationGroup = 'Setări';

    protected static ?string $navigationLabel = 'Setări CRM';

    protected static ?string $title = 'Setări CRM și ofertare';

    protected static ?int $navigationSort = 20;

    protected string $view = 'filament.crm.settings';

    public ?array $data = [];

    /** Shown exactly once, right after generation; never stored in clear and never re-readable. */
    public ?string $newToken = null;

    public static function canAccess(): bool
    {
        return Gate::allows('settings.manage');
    }

    public function mount(): void
    {
        Settings::flush();
        $this->form->fill([
            'default_assignee_id' => Settings::get('crm.default_assignee_id'),
            'notification_emails' => array_values((array) Settings::get('crm.notification_emails', [])),
            'auto_quote_enabled' => (bool) Settings::get('crm.auto_quote_enabled', true),
            'offer_followup_days' => (int) Settings::get('crm.offer_followup_days', 5),
            'offer_valid_days' => (int) Settings::get('crm.offer_valid_days', 30),
            'offer_link_days' => (int) Settings::get('crm.offer_link_days', 30),
            'default_currency' => Settings::get('offers.default_currency', 'EUR'),
            'default_vat_mode' => Settings::get('offers.default_vat_mode', 'unknown'),
            'default_vat_rate' => MoneyInput::bpToPercent(Settings::get('offers.default_vat_rate_bp')),
            'company' => [
                'name' => Settings::get('company.name'), 'legal_name' => Settings::get('company.legal_name'),
                'cui' => Settings::get('company.cui') ?? Settings::get('company.tax_id'), 'reg_com' => Settings::get('company.reg_com') ?? Settings::get('company.reg_no'),
                'address' => Settings::get('company.address'), 'email' => Settings::get('company.email'), 'phone' => Settings::get('company.phone'),
                'website' => Settings::get('company.website'), 'logo_text' => Settings::get('company.logo_text'),
            ],
            'study_fee_min' => MoneyInput::fromMinor((int) Settings::get('crm.study_fee_min_minor', 50000)),
            'study_fee_max' => MoneyInput::fromMinor((int) Settings::get('crm.study_fee_max_minor', 100000)),
            'study_fee_currency' => Settings::get('crm.study_fee_currency', 'RON'),
            'study_fee_vat_mode' => Settings::get('crm.study_fee_vat_mode', 'unknown'),
            'study_fee_vat_rate' => MoneyInput::bpToPercent(Settings::get('crm.study_fee_vat_rate_bp')),
            'study_fee_confirmed' => (bool) Settings::get('crm.study_fee_confirmed', false),
        ]);
    }

    public function form(Schema $schema): Schema
    {
        $money = fn (string $n, string $l) => TextInput::make($n)->label($l)->required()->regex(MoneyInput::PATTERN)->validationMessages(['regex' => 'Sumă invalidă. '.MoneyInput::HELP]);
        $pct = fn (string $n, string $l) => TextInput::make($n)->label($l)->regex('/^\d{1,3}([.,]\d{1,2})?$/')->suffix('%')->helperText('Lasă gol dacă nu este confirmată.');

        return $schema->statePath('data')->columns(1)->components([
            Section::make('Preluarea cererilor')->columns(2)->schema([
                Select::make('default_assignee_id')->label('Responsabil implicit')->options(fn () => Crm::staffOptions())->searchable()->placeholder('Niciunul — cererile intră fără responsabil și sunt semnalate')
                    ->helperText('Cererile noi îi sunt alocate automat. Fără responsabil implicit, ecranul „Astăzi” le semnalează ca eroare.'),
                TagsInput::make('notification_emails')->label('E-mailuri pentru notificări interne')->placeholder('adresa@firma.ro, apoi Enter')
                    ->nestedRecursiveRules(['email'])->helperText('Primesc anunțul pentru fiecare cerere nouă.'),
                Toggle::make('auto_quote_enabled')->label('Pregătește automat devizul când clientul alege „Trimite-mi devizul”')->columnSpanFull()
                    ->helperText('Devizul se pregătește ca ciornă și apare la „Astăzi → Devize de aprobat”. Nu pleacă niciodată fără „Aprob trimiterea”. Oprit = cererea intră normal, iar oferta se face manual.'),
            ]),
            Section::make('Praguri și valori implicite pentru oferte')->columns(3)->schema([
                TextInput::make('offer_followup_days')->label('Ofertă fără răspuns după (zile)')->numeric()->integer()->minValue(1)->maxValue(90)->required()->helperText('Apare în „Astăzi” după acest număr de zile de la trimitere.'),
                TextInput::make('offer_valid_days')->label('Valabilitatea ofertei (zile)')->numeric()->integer()->minValue(1)->maxValue(365)->required(),
                TextInput::make('offer_link_days')->label('Valabilitatea linkului privat (zile)')->numeric()->integer()->minValue(1)->maxValue(365)->required(),
                Select::make('default_currency')->label('Moneda implicită')->options(OfferEditor::CURRENCIES)->required(),
                Select::make('default_vat_mode')->label('Regim TVA implicit')->options(OfferEditor::VAT_MODES)->required(),
                $pct('default_vat_rate', 'Cota TVA implicită'),
            ]),
            Section::make('Datele furnizorului în documente')->description('Apar în antetul PDF/DOCX/XLSX și în contracte. CUI-ul și numărul de registru sunt aceleași cu cele din „Date firmă și subsol”. Nimic nu este completat din oficiu.')
                ->columns(2)->statePath('company')->schema([
                    TextInput::make('name')->label('Denumire comercială')->maxLength(190),
                    TextInput::make('legal_name')->label('Denumire juridică')->maxLength(190),
                    TextInput::make('cui')->label('CUI')->maxLength(20),
                    TextInput::make('reg_com')->label('Nr. Registrul Comerțului')->maxLength(30),
                    TextInput::make('address')->label('Adresa pentru documente')->maxLength(250)->helperText('Goală = se compune din adresa de pe site.')->columnSpanFull(),
                    TextInput::make('email')->label('E-mail')->email()->maxLength(190),
                    TextInput::make('phone')->label('Telefon')->maxLength(30),
                    TextInput::make('website')->label('Site')->maxLength(190),
                    TextInput::make('logo_text')->label('Text în antet (când nu există logo)')->maxLength(60),
                ]),
            Section::make('Studiu tehnico-financiar')->description('Politică „de confirmat”: până la bifarea confirmării, ofertele de studiu pot fi pregătite, dar nu pot fi trimise.')
                ->columns(3)->schema([
                    $money('study_fee_min', 'Taxă minimă'),
                    $money('study_fee_max', 'Taxă maximă'),
                    Select::make('study_fee_currency')->label('Monedă')->options(OfferEditor::CURRENCIES)->required(),
                    Select::make('study_fee_vat_mode')->label('Regim TVA')->options(OfferEditor::VAT_MODES)->required(),
                    $pct('study_fee_vat_rate', 'Cota TVA'),
                    Toggle::make('study_fee_confirmed')->label('Politica și sumele sunt confirmate de conducere')->inline(false)
                        ->helperText('Confirmarea este înregistrată în jurnalul de audit, cu numele tău.'),
                ]),
        ]);
    }

    public function save(): void
    {
        abort_unless(Gate::allows('settings.manage'), 403);
        $s = $this->form->getState();
        $min = MoneyInput::toMinor($s['study_fee_min'], 'data.study_fee_min', false);
        $max = MoneyInput::toMinor($s['study_fee_max'], 'data.study_fee_max', false);
        if ($max < $min) {
            $this->addError('data.study_fee_max', 'Taxa maximă nu poate fi mai mică decât cea minimă.');

            return;
        }
        $company = array_map(fn ($v) => filled($v) ? trim((string) $v) : null, $s['company'] ?? []);
        $values = [
            'crm.default_assignee_id' => [filled($s['default_assignee_id'] ?? null) ? (int) $s['default_assignee_id'] : null, 'crm'],
            'crm.notification_emails' => [array_values(array_unique(array_map(fn ($e) => strtolower(trim($e)), (array) ($s['notification_emails'] ?? [])))), 'crm'],
            'crm.auto_quote_enabled' => [(bool) ($s['auto_quote_enabled'] ?? false), 'crm'],
            'crm.offer_followup_days' => [(int) $s['offer_followup_days'], 'crm'],
            'crm.offer_valid_days' => [(int) $s['offer_valid_days'], 'crm'],
            'crm.offer_link_days' => [(int) $s['offer_link_days'], 'crm'],
            'offers.default_currency' => [$s['default_currency'], 'offers'],
            'offers.default_vat_mode' => [$s['default_vat_mode'], 'offers'],
            'offers.default_vat_rate_bp' => [MoneyInput::percentToBp($s['default_vat_rate'] ?? null, 'data.default_vat_rate'), 'offers'],
            'company.name' => [$company['name'] ?? null, 'company'], 'company.legal_name' => [$company['legal_name'] ?? null, 'company'],
            'company.cui' => [$company['cui'] ?? null, 'company'], 'company.reg_com' => [$company['reg_com'] ?? null, 'company'],
            'company.address' => [$company['address'] ?? null, 'company'], 'company.email' => [$company['email'] ?? null, 'company'],
            'company.phone' => [$company['phone'] ?? null, 'company'], 'company.website' => [$company['website'] ?? null, 'company'],
            'company.logo_text' => [$company['logo_text'] ?? null, 'company'],
            'crm.study_fee_min_minor' => [$min, 'crm'], 'crm.study_fee_max_minor' => [$max, 'crm'],
            'crm.study_fee_currency' => [$s['study_fee_currency'], 'crm'], 'crm.study_fee_vat_mode' => [$s['study_fee_vat_mode'], 'crm'],
            'crm.study_fee_vat_rate_bp' => [MoneyInput::percentToBp($s['study_fee_vat_rate'] ?? null, 'data.study_fee_vat_rate'), 'crm'],
            'crm.study_fee_confirmed' => [(bool) $s['study_fee_confirmed'], 'crm'],
        ];
        $before = $after = [];
        foreach ($values as $key => [$value, $group]) {
            $old = Settings::get($key);
            if ($old !== $value) {
                $before[$key] = $old;
                $after[$key] = $value;
                Settings::set($key, $value, $group);
            }
        }
        if ($after) {
            $this->audit('crm.settings.updated', $before, $after);
        }
        Notification::make()->title($after ? 'Setările au fost salvate' : 'Nicio modificare')->success()->send();
    }

    private function audit(string $action, ?array $before, ?array $after): void
    {
        AuditLog::create([
            'user_id' => auth()->id(), 'action' => $action, 'before' => $before, 'after' => $after,
            'ip' => request()?->ip(), 'user_agent' => mb_substr((string) request()?->userAgent(), 0, 255) ?: null, 'created_at' => now(),
        ]);
    }

    public function legacyApiEnabled(): bool
    {
        return (bool) config('podreg.legacy_api.enabled');
    }

    public function legacyTokenExists(): bool
    {
        return filled(Settings::get(LegacyApiController::TOKEN_SETTING));
    }

    public function rotateTokenAction(): Action
    {
        return Action::make('rotateToken')
            ->label(fn () => $this->legacyTokenExists() ? 'Rotește tokenul' : 'Generează token')->icon('heroicon-o-key')->color('warning')
            ->requiresConfirmation()
            ->modalDescription(fn () => $this->legacyTokenExists()
                ? 'Tokenul actual încetează imediat să funcționeze: pluginurile vechi nu vor mai putea trimite cereri până când nu primesc tokenul nou.'
                : 'Se generează un token nou. Îl vei vedea o singură dată.')
            ->action(function () {
                abort_unless(Gate::allows('settings.manage'), 403);
                $this->newToken = LegacyApiController::rotateToken();
                $this->audit('crm.legacy_api.token_rotated', null, ['rotated' => true]); // never the token itself
                Notification::make()->title('Token generat — copiază-l acum')->warning()->send();
            });
    }
}
