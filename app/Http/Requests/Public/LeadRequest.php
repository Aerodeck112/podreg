<?php

namespace App\Http\Requests\Public;

use App\Enums\ProjectStage;
use App\Support\Money;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Validation\Rule;

/** Server-side validation shared by the model form, the contact form and the generic configurator. */
class LeadRequest extends FormRequest
{
    public const MIN_SECONDS = 3;

    public const TIMELINES = ['under_90_days', '3_6_months', '6_12_months', 'later', 'unknown'];

    public const LAND = ['confirmed', 'searching', 'none', 'unknown'];

    public const UTILITIES = ['electricity', 'water', 'sewage', 'road_access'];

    public const STRUCTURES = ['lemn_masiv', 'lemn_profilat', 'structura_lemn', 'nu_stiu'];

    public const CHANNELS = ['phone', 'email', 'whatsapp'];

    public const COUNTRIES = ['RO', 'FR', 'BG', 'AT', 'RS', 'DE', 'IT', 'CH', 'BE', 'HU', 'MD', 'GB', 'ES', 'NL'];

    /** Budget intervals per currency in minor units [min, max|null]. No conversion between currencies. */
    public const BUDGETS = [
        'EUR' => ['b1' => [0, 2500000], 'b2' => [2500000, 5000000], 'b3' => [5000000, 10000000], 'b4' => [10000000, 20000000], 'b5' => [20000000, null]],
        'RON' => ['b1' => [0, 12500000], 'b2' => [12500000, 25000000], 'b3' => [25000000, 50000000], 'b4' => [50000000, 100000000], 'b5' => [100000000, null]],
    ];

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        // Formularul cu JS trimite la /api/leads (fără prefix de limbă): mesajele de validare urmează limba paginii.
        $locale = $this->input('locale');
        $known = array_is_list($all = (array) config('podreg.locales', [])) ? $all : array_keys($all);
        if (is_string($locale) && in_array($locale, $known, true)) {
            app()->setLocale($locale);
        }

        $this->merge([
            'option_ids' => array_values(array_filter(array_map('intval', (array) $this->input('option_ids', [])))),
            'budget_unknown' => $this->boolean('budget_unknown'),
            'wants_call' => $this->boolean('wants_call'),
            'marketing' => $this->boolean('marketing'),
        ]);
    }

    public function rules(): array
    {
        $form = (string) $this->input('form');
        $needsMessage = $form === 'contact' || ($form === 'model' && $this->input('intent') === 'modify');

        return [
            'form' => ['required', Rule::in(['model', 'contact', 'configurator'])],
            'intent' => ['nullable', Rule::in(['send_quote', 'modify'])],
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'email' => [$form === 'configurator' || $this->input('intent') === 'send_quote' ? 'required' : 'required_without:phone', 'nullable', 'email', 'max:190'],
            'phone' => ['required_without:email', 'nullable', 'string', 'max:40', 'regex:/^[0-9+().\/\s-]{6,40}$/'],
            'preferred_channel' => ['nullable', Rule::in(self::CHANNELS)],
            'location' => ['nullable', 'string', 'max:190'],
            'country' => ['nullable', Rule::in(self::COUNTRIES)],
            'project_stage' => [$form === 'configurator' ? 'required' : 'nullable', Rule::enum(ProjectStage::class)],
            'message' => [$needsMessage ? 'required' : 'nullable', 'string', 'max:5000'],
            'item_id' => ['required_if:form,model', 'nullable', 'integer'],
            'option_ids' => ['array', 'max:40'],
            'option_ids.*' => ['integer'],
            'price_hash' => ['nullable', 'string', 'size:64'],
            'sqm' => ['required_if:form,configurator', 'nullable', 'string', 'max:10'],
            'levels' => ['nullable', 'integer', 'min:1', 'max:3'],
            'structure_type' => ['nullable', Rule::in(self::STRUCTURES)],
            'budget' => ['nullable', Rule::in(array_keys(self::budgetOptions()))],
            'budget_unknown' => ['boolean'],
            'timeline' => ['nullable', Rule::in(self::TIMELINES)],
            'land_status' => ['nullable', Rule::in(self::LAND)],
            'access_notes' => ['nullable', 'string', 'max:1000'],
            'utilities' => ['nullable', 'array'],
            'utilities.*' => [Rule::in(self::UTILITIES)],
            'wants_call' => ['boolean'],
            'privacy' => ['accepted'],
            'marketing' => ['boolean'],
            'attachment' => ['nullable', 'file', 'max:10240', 'mimes:pdf,jpg,jpeg,png,webp'],
            'idempotency_key' => ['required', 'string', 'min:16', 'max:80', 'regex:/^[A-Za-z0-9_-]+$/'],
            'page_url' => ['nullable', 'string', 'max:1000'],
            'utm' => ['nullable', 'array'],
        ];
    }

    public function attributes(): array
    {
        return [
            'name' => __('nume'), 'email' => __('e-mail'), 'phone' => __('telefon'), 'message' => __('mesaj'),
            'sqm' => __('suprafață'), 'project_stage' => __('stadiul proiectului'), 'attachment' => __('atașament'),
            'privacy' => __('informarea privind datele personale'), 'country' => __('țară'), 'location' => __('localitate'),
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => __('Scrie numele tău, ca să știm cui răspundem.'),
            'email.required' => __('Scrie adresa de e-mail la care trimitem devizul.'),
            'email.required_without' => __('Lasă un telefon sau o adresă de e-mail, ca să îți putem răspunde.'),
            'phone.required_without' => __('Lasă un telefon sau o adresă de e-mail, ca să îți putem răspunde.'),
            'email.email' => __('Adresa de e-mail nu pare completă. Verifică formatul: nume@domeniu.ro'),
            'phone.regex' => __('Numărul de telefon poate conține doar cifre, spații și semnul +.'),
            'message.required' => __('Scrie pe scurt ce ai vrea să schimbi sau să afli.'),
            'project_stage.required' => __('Alege stadiul în care se află proiectul.'),
            'sqm.required_if' => __('Alege suprafața construită.'),
            'privacy.accepted' => __('Bifează că ai citit informarea privind datele personale.'),
            'attachment.max' => __('Fișierul depășește 10 MB. Trimite o variantă mai mică sau scrie-ne pe e-mail.'),
            'attachment.mimes' => __('Acceptăm fișiere PDF, JPG, PNG sau WebP.'),
            'idempotency_key.required' => __('Formularul a expirat. Reîncarcă pagina și trimite din nou.'),
        ];
    }

    /** Same page, at the form (classic POST flow). Only same-origin paths are accepted. */
    public function backUrl(): string
    {
        $prev = (string) ($this->headers->get('referer') ?: $this->input('page_url') ?: '/'); // raw: url()->previous() would trim the trailing slash
        if (parse_url($prev, PHP_URL_HOST) && parse_url($prev, PHP_URL_HOST) !== $this->getHost()) {
            $prev = '/';
        }
        $path = parse_url($prev, PHP_URL_PATH) ?: '/';
        $query = parse_url($prev, PHP_URL_QUERY);
        $form = in_array($this->input('form'), ['model', 'contact', 'configurator'], true) ? $this->input('form') : 'contact';

        return $path.($query ? '?'.$query : '').'#cerere-'.$form;
    }

    protected function getRedirectUrl()
    {
        return $this->backUrl();
    }

    /** Honeypot filled, or submitted faster than a person can type => quarantine (still stored, reviewable). */
    public function suspectedSpam(): bool
    {
        if (trim((string) $this->input('website')) !== '') {
            return true;
        }
        try {
            $rendered = (int) Crypt::decryptString((string) $this->input('_t'));
        } catch (\Throwable) {
            return true;
        }

        return (time() - $rendered) < self::MIN_SECONDS;
    }

    public static function token(?int $at = null): string
    {
        return Crypt::encryptString((string) ($at ?? time()));
    }

    /** @return array<string,string> "EUR:b2" => "25.000 – 50.000 EUR" (each currency has its own intervals; nothing is converted) */
    public static function budgetOptions(?string $locale = null): array
    {
        $locale ??= app()->getLocale();
        $out = [];
        foreach (self::BUDGETS as $cur => $ranges) {
            foreach ($ranges as $code => [$min, $max]) {
                $out["{$cur}:{$code}"] = match (true) {
                    $min === 0 => __('sub :max', ['max' => Money::of($max, $cur)->format($locale)]),
                    $max === null => __('peste :min', ['min' => Money::of($min, $cur)->format($locale)]),
                    default => number_format(intdiv($min, 100), 0, '', $locale === 'en' ? ',' : '.').' – '.Money::of($max, $cur)->format($locale),
                };
            }
        }

        return $out;
    }

    /** @return array{0:?int,1:?int,2:?string} */
    public function budget(): array
    {
        if ($this->boolean('budget_unknown') || ! $this->filled('budget')) {
            return [null, null, null];
        }
        [$cur, $range] = explode(':', (string) $this->input('budget'));
        [$min, $max] = self::BUDGETS[$cur][$range];

        return [$min, $max, $cur];
    }
}
