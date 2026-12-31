<?php

namespace Database\Seeders;

use App\Domain\Chat\ChatSettings;
use App\Domain\Cms\HtmlSanitizer;
use App\Domain\Cms\RevisionService;
use App\Models\MenuItem;
use App\Models\Page;
use App\Models\Shop\TermsVersion;
use App\Support\Settings;
use App\View\Nav;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Paginile legale în română: termeni și condiții, confidențialitate, cookie-uri.
 * Textul stă în database/fixtures/legal/*.md; datele firmei și duratele de păstrare se iau din setări la însămânțare
 * (marcaje [[company.cui]], [[retention.chat_days]] …), deci nu există date ale firmei scrise de două ori.
 *
 * Idempotent și sigur în producție:
 *  - păstrează adresele vechi (pagina importată cu același `code` este preluată; starea importată rămâne ca revizie „original”);
 *  - fiecare actualizare lasă o revizie nouă;
 *  - NU suprascrie o pagină editată de un om după ultima însămânțare (compară cu hash-ul ultimei versiuni scrise de seeder,
 *    păstrat în setarea `legal.seeded.<code>`). O pagină rescrisă de reîncărcarea snapshotului (fără revizie de utilizator)
 *    este readusă la textul legal — rulează seederul după fiecare `load-snapshot`.
 *
 * Textele sunt redactate de un asistent AI și NU au fost validate de un jurist: vezi docs/JURIDIC.md.
 */
class LegalPagesSeeder extends Seeder
{
    public const VERSION = '2026-12-31';

    /** code (= slug RO, identic cu site-ul vechi) => metadate */
    public const PAGES = [
        'termeni-si-conditii' => [
            'title' => 'Termeni și condiții',
            'menu' => 'Termeni și condiții',
            'summary' => 'Regulile de folosire a site-ului și condițiile generale de vânzare PODREG: prețuri informative, kituri EXW Răstolița, comenzi online prin transfer bancar, dreptul de retragere și garanția legală.',
            'seo_title' => 'Termeni și condiții | PODREG',
        ],
        'politica-de-confidentialitate' => [
            'title' => 'Politica de confidențialitate',
            'menu' => 'Confidențialitate',
            'summary' => 'Ce date personale colectează site-ul PODREG, în ce scop, cât timp le păstrează și cum îți exerciți drepturile prevăzute de GDPR.',
            'seo_title' => 'Politica de confidențialitate | PODREG',
        ],
        'politica-de-cookie' => [
            'title' => 'Politica de cookie-uri',
            'menu' => 'Cookie-uri',
            'summary' => 'Lista exactă a cookie-urilor și a datelor păstrate în browser de site-ul PODREG, la ce folosesc și cum îți schimbi alegerea.',
            'seo_title' => 'Politica de cookie-uri | PODREG',
        ],
    ];

    public function run(): void
    {
        Settings::flush();
        $revisions = app(RevisionService::class);

        foreach (self::PAGES as $code => $meta) {
            $content = self::content($code);
            $hash = self::hash($content);
            $seeded = (array) Settings::get('legal.seeded.'.$code, []);
            $page = Page::withTrashed()->where('code', $code)->first();

            if ($page?->trashed()) {
                $this->command?->warn("/{$code}/: pagina a fost ștearsă din CMS — nu o recreez. Restaureaz-o din coș dacă a fost o greșeală.");

                continue;
            }
            if (! $page) {
                $page = new Page(['code' => $code, 'template' => 'legal', 'slug' => ['ro' => $code], 'status' => 'draft', 'published_locales' => []]);
                $this->apply($page, $content);
                $revisions->record($page, 'manual', 'Text legal însămânțat, versiunea '.self::VERSION);
                $state = 'creată';
            } elseif (self::hash(self::current($page)) === $hash) {
                $state = $this->publish($page) ? 'publicată (text neschimbat)' : 'neschimbată';
            } elseif ($this->editedByHuman($page, $seeded)) {
                $this->command?->warn("/{$code}/: pagina a fost modificată din CMS după ultima însămânțare — NU o suprascriu.");

                continue;
            } else {
                $revisions->ensureBaseline($page); // starea importată / anterioară rămâne recuperabilă
                $this->apply($page, $content);
                $revisions->record($page, 'manual', 'Text legal actualizat de seeder, versiunea '.self::VERSION);
                $state = 'actualizată';
            }
            Settings::set('legal.seeded.'.$code, ['hash' => $hash, 'version' => self::VERSION, 'at' => now()->toIso8601String()], 'legal');
            $this->command?->info("/{$code}/: {$state}.");
        }

        $this->settings();
        $this->menu();
        $this->shopTermsDraft();
        Nav::flush();
    }

    // ---- conținut ---------------------------------------------------------------------------------------------------

    /** @return array{title:string,summary:string,blocks:list<array<string,mixed>>,seo:array<string,string>} */
    public static function content(string $code): array
    {
        $meta = self::PAGES[$code];
        $html = (string) HtmlSanitizer::clean(Str::markdown(self::fill(self::source($code)), ['html_input' => 'escape', 'allow_unsafe_links' => false]));
        $blocks = [];
        foreach (preg_split('#(?=<h2[\s>])#u', $html, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $part) {
            if (trim($part) !== '') {
                $blocks[] = ['type' => 'rich_text', 'enabled' => true, 'data' => ['html' => trim($part)]];
            }
        }

        return [
            'title' => $meta['title'],
            'summary' => $meta['summary'],
            'blocks' => $blocks,
            'seo' => ['title' => $meta['seo_title'], 'description' => $meta['summary']],
        ];
    }

    public static function source(string $code): string
    {
        return (string) file_get_contents(database_path('fixtures/legal/'.$code.'.md'));
    }

    /** Textul paginii fără marcaje Markdown — pentru câmpul text simplu al termenilor din checkout. */
    public static function plainText(string $code): string
    {
        $text = self::fill(self::source($code));
        $text = (string) preg_replace('/\[([^\]]+)\]\((\/[^)]*)\)/u', '$1 (www.podreg.ro$2)', $text);   // linkuri interne
        $text = (string) preg_replace('/\[([^\]]+)\]\((https?:[^)]*)\)/u', '$1 ($2)', $text);
        $text = (string) preg_replace('/^#{2,3}\s*(.+)$/mu', "\n$1", $text);
        $text = (string) preg_replace('/^>\s?/mu', '', $text);
        $text = str_replace(['**', '`'], '', $text);

        return trim((string) preg_replace("/\n{3,}/", "\n\n", $text));
    }

    /** Înlocuiește marcajele [[…]] cu valorile din setări; blocurile [[#if cheie]]…[[/if]] dispar când valoarea lipsește. */
    public static function fill(string $text): string
    {
        $values = self::values();
        $keep = fn ($m) => filled($values[$m[1]] ?? null) ? $m[2] : '';
        $text = (string) preg_replace_callback('/^\[\[#if ([a-z_.]+)\]\]\n(.*?)^\[\[\/if\]\]\n/msu', $keep, $text); // bloc pe rânduri proprii
        $text = (string) preg_replace_callback('/\[\[#if ([a-z_.]+)\]\](.*?)\[\[\/if\]\]/su', $keep, $text);          // în interiorul unui rând

        return (string) preg_replace_callback('/\[\[([a-z_.]+)\]\]/u', function ($m) use ($values) {
            if (! array_key_exists($m[1], $values) || blank($values[$m[1]])) {
                throw new \RuntimeException("Text legal: lipsește valoarea pentru [[{$m[1]}]]. Rulează întâi CompanySeeder sau completează „Date firmă”.");
            }

            return e((string) $values[$m[1]]);
        }, $text);
    }

    /** @return array<string,mixed> */
    public static function values(): array
    {
        $s = fn (string $key) => is_scalar($v = Settings::get($key)) && trim((string) $v) !== '' ? trim((string) $v) : null;
        $address = $s('company.address') ?? (implode(', ', array_filter([
            trim(($s('company.locality') ?? '').' '.Str::lcfirst($s('company.street') ?? '')),
            $s('company.postal_code') ? 'cod poștal '.$s('company.postal_code') : null,
            $s('company.county') ? 'județul '.$s('company.county') : null,
            'România',
        ])));
        $website = $s('company.website') ?? 'https://www.podreg.ro';
        $retention = fn (string $key) => (int) (Settings::get('privacy.retention.'.$key) ?? config('ops.privacy.defaults')['privacy.retention.'.$key]);

        return [
            'company.legal_name' => $s('company.legal_name'),
            'company.cui' => $s('company.cui'),
            'company.reg_com' => $s('company.reg_com'),
            'company.euid' => $s('company.euid'),
            'company.address' => $address,
            'company.phone' => $s('company.phone') ?? config('podreg.company.phone_display'),
            'company.email' => $s('company.email'),
            'company.website_label' => (string) preg_replace('#^https?://|/$#', '', $website),
            'retention.spam_days' => $retention('spam_days'),
            'retention.lost_leads_months' => $retention('lost_leads_months'),
            'retention.inactive_leads_months' => $retention('inactive_leads_months'),
            'retention.payment_proofs_months' => $retention('payment_proofs_months'),
            'retention.audit_months' => $retention('audit_months'),
            'retention.chat_days' => (int) ChatSettings::get('retention_days', 90),
            'session.cookie' => (string) config('session.cookie'),
            'session.lifetime' => (int) config('session.lifetime'),
        ];
    }

    /** Amprenta conținutului românesc al unei pagini (ce scrie seederul). */
    public static function hash(array $content): string
    {
        return hash('sha256', (string) json_encode([$content['title'], $content['summary'], $content['blocks'], $content['seo']], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    /** @return array{title:mixed,summary:mixed,blocks:mixed,seo:mixed} */
    public static function current(Page $page): array
    {
        return ['title' => $page->t('title', 'ro', false), 'summary' => $page->t('summary', 'ro', false), 'blocks' => $page->t('blocks', 'ro', false), 'seo' => $page->t('seo', 'ro', false)];
    }

    // ---- scriere ----------------------------------------------------------------------------------------------------

    private function apply(Page $page, array $content): void
    {
        $page->template = 'legal';
        foreach (['title', 'summary', 'blocks', 'seo'] as $field) {
            $page->setT($field, 'ro', $content[$field]);
        }
        if (blank($page->t('slug', 'ro', false))) {
            $page->setT('slug', 'ro', $page->code);
        }
        $page->status = 'published';
        $page->published_locales = array_values(array_unique(array_merge(['ro'], (array) $page->published_locales)));
        $page->save();
    }

    private function publish(Page $page): bool
    {
        if ($page->status === 'published' && in_array('ro', (array) $page->published_locales, true)) {
            return false;
        }
        $page->status = 'published';
        $page->published_locales = array_values(array_unique(array_merge(['ro'], (array) $page->published_locales)));
        $page->save();

        return true;
    }

    /**
     * Pagina diferă de noul text. Este editare umană dacă seederul a scris-o deja, conținutul nu mai este cel scris atunci
     * și există o revizie făcută de un utilizator după acel moment. O pagină neatinsă de seeder (importată) sau rescrisă de
     * reîncărcarea snapshotului (fără revizie de utilizator) nu este editare umană.
     */
    private function editedByHuman(Page $page, array $seeded): bool
    {
        if (empty($seeded['hash']) || self::hash(self::current($page)) === $seeded['hash']) {
            return false;
        }

        return $page->revisions()->whereNotNull('user_id')->where('kind', '!=', 'autosave')
            ->where('created_at', '>=', Carbon::parse($seeded['at'] ?? now())->utc())->exists();
    }

    private function settings(): void
    {
        // formularele de cerere leagă bifa de informare de această adresă și rețin versiunea politicii pe fiecare cerere
        if (blank(Settings::get('legal.privacy_url'))) {
            Settings::set('legal.privacy_url', '/politica-de-confidentialitate/', 'legal');
        }
        if (data_get(Settings::get('legal.seeded.politica-de-confidentialitate'), 'version') === self::VERSION && Settings::get('legal.privacy_version') !== self::VERSION) {
            Settings::set('legal.privacy_version', self::VERSION, 'legal');
        }
    }

    /** Linkurile legale din subsol: adaugă doar ce lipsește; nu atinge elementele existente. */
    private function menu(): void
    {
        $existing = MenuItem::where('menu', 'legal')->get();
        $position = (int) $existing->max('position');
        foreach (self::PAGES as $code => $meta) {
            $page = Page::where('code', $code)->first();
            if (! $page) {
                continue;
            }
            $linked = $existing->contains(fn (MenuItem $m) => ($m->linkable_type === $page->getMorphClass() && (int) $m->linkable_id === $page->id)
                || str_contains((string) json_encode($m->url), $code));
            if (! $linked) {
                MenuItem::create(['menu' => 'legal', 'label' => ['ro' => $meta['menu']], 'linkable_type' => $page->getMorphClass(), 'linkable_id' => $page->id,
                    'position' => ++$position, 'is_active' => true]);
            }
        }
    }

    /**
     * Termenii din checkout sunt versiuni separate, aprobate de om (Admin → Magazin → Termeni). Seederul pregătește doar o
     * CIORNĂ cu același text, dacă nu există nicio versiune; aprobarea rămâne un click al administratorului magazinului.
     */
    private function shopTermsDraft(): void
    {
        if (! Schema::hasTable('terms_versions')) {
            return;
        }
        $body = self::plainText('termeni-si-conditii');
        $mine = TermsVersion::where('code', 'shop_terms')->where('locale', 'ro')->where('status', 'draft')->where('title', 'like', 'Termeni și condiții PODREG%')->first();
        if ($mine) {
            if ($mine->body !== $body) {
                $mine->update(['body' => $body, 'title' => 'Termeni și condiții PODREG ('.self::VERSION.')']);
            }

            return;
        }
        if (TermsVersion::where('code', 'shop_terms')->where('locale', 'ro')->exists()) {
            return;
        }
        TermsVersion::create(['code' => 'shop_terms', 'locale' => 'ro', 'version' => 1, 'title' => 'Termeni și condiții PODREG ('.self::VERSION.')', 'body' => $body, 'status' => 'draft']);
        $this->command?->info('Magazin: ciornă de termeni creată (neaprobată). Aprobarea se face din Admin → Magazin → Termeni.');
    }
}
