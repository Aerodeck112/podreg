<?php

namespace Tests\Feature\I18n;

use App\Domain\Seo\Urls;
use App\Mail\OutboxMail;
use App\Models\CatalogItem;
use App\Models\Category;
use App\Models\Lead;
use App\Models\OutboxMessage;
use App\Support\Settings;
use App\View\ItemPresenter;
use App\View\Nav;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Public\PublicTestCase;

/**
 * Paginile publice, validarea și e-mailul de confirmare în EN / FR / BG.
 * Limbile sunt activate DOAR în test (site.published_locales); în aplicație rămân nepublicate până la revizia nativă.
 */
class I18nPublicPagesTest extends PublicTestCase
{
    /** Texte românești de interfață care nu au voie să apară pe o pagină tradusă. */
    private const RO_CONTROL = [
        'Trimite', 'Nume și prenume', 'Necesită ofertă', 'Cere o ofertă', 'Suprafața construită', 'Despre noi', 'Servicii', 'Proiecte',
        'Acasă', 'Telefon', 'Mesajul tău', 'Sună', 'fără TVA', 'Politica de confidențialitate', 'Setări cookies', 'Accept toate', 'Doar necesare',
        'Stadiul proiectului', 'Trimite cererea', 'Configurația ta', 'Ce conține estimarea', 'Sari la conținut', 'Meniu', 'Limba', 'Afacere de familie',
        'Deviz', 'Alege', 'Cum preferi', 'Scrie-ne', 'Vezi ', 'România',
    ];

    /** Nume proprii care păstrează diacritice românești în orice limbă. */
    private const NAMES = ['Răstolița', 'Mureș', 'Călimani', 'Poiana Mărului', 'Română'];

    private function publishAll(): void
    {
        Settings::set('site.published_locales', ['ro', 'en', 'fr', 'bg']);
    }

    public static function pages(): array
    {
        $out = [];
        foreach (['en', 'fr', 'bg'] as $l) {
            foreach (['home', 'contact', 'configurator', 'process', 'services', 'about', 'projects'] as $page) {
                $out["{$l} {$page}"] = [$l, $page];
            }
        }

        return $out;
    }

    private function visibleText(string $html): string
    {
        $html = preg_replace('#<(script|style)\b.*?</\1>#su', ' ', $html);
        // textul vizibil + atributele citite de utilizator sau de cititoarele de ecran
        preg_match_all('/\b(?:alt|title|placeholder|aria-label|content|data-txt-[a-z-]+|data-label)="([^"]*)"/u', $html, $attrs);

        return html_entity_decode(strip_tags(str_replace('<', ' <', $html)).' '.implode(' | ', $attrs[1]), ENT_QUOTES | ENT_HTML5);
    }

    public function test_translations_are_prepared_but_not_published_by_default(): void
    {
        $this->assertSame(['ro'], Urls::siteLocales());
        $this->get('/')->assertOk();
        // limbă neactivată: nicio pagină; adresele ei merg temporar (302) către echivalentul în română
        foreach (['/en/' => '/', '/fr/' => '/', '/bg/' => '/', '/en/contact/' => '/contact/', '/fr/contact/' => '/contact/', '/bg/kontakt/' => '/contact/'] as $url => $to) {
            $this->assertSame($to, $this->get($url)->assertStatus(302)->headers->get('Location'), $url);
        }
    }

    #[DataProvider('pages')]
    public function test_system_page_renders_in_its_language(string $locale, string $page): void
    {
        $this->publishAll();
        $url = Urls::system($page, $locale);
        $this->assertStringStartsWith("/{$locale}/", $url);

        $html = $this->get($url)->assertOk()->getContent();
        $this->assertStringContainsString('<html lang="'.$locale.'"', $html);

        $text = $this->visibleText($html);
        foreach (self::RO_CONTROL as $ro) {
            $this->assertDoesNotMatchRegularExpression('/(?<![\p{L}])'.preg_quote($ro, '/').'(?![\p{L}])/u', $text, "Text românesc „{$ro}” pe {$url}");
        }
        // orice alt rest românesc: litere pe care EN/BG nu le au (FR folosește â și î)
        $rx = $locale === 'fr' ? '/[^\n|]{0,40}[ășțĂȘȚ][^\n|]{0,40}/u' : '/[^\n|]{0,40}[ăâîșțĂÂÎȘȚ][^\n|]{0,40}/u';
        preg_match_all($rx, str_replace(self::NAMES, '', $text), $m);
        $this->assertSame([], array_values(array_unique(array_map('trim', $m[0]))), "Text românesc rămas pe {$url}");

        if ($locale === 'bg') {
            $this->assertMatchesRegularExpression('/\p{Cyrillic}{4,}/u', $text);
            $this->assertGreaterThan(200, preg_match_all('/\p{Cyrillic}/u', $text));
        }
    }

    public function test_key_interface_texts_use_the_technical_dictionary(): void
    {
        $this->publishAll();
        $expect = [
            'en' => ['contact' => ['Write to us about your project', 'Send the request', 'Your message'], 'configurator' => ['Built footprint area', 'indicative estimate', 'self-assembly']],
            'fr' => ['contact' => ['Parlez-nous de votre projet', 'Envoyer la demande', 'Votre message'], 'configurator' => ['Emprise au sol', 'estimation indicative', 'auto-montage']],
            'bg' => ['contact' => ['Пишете ни за Вашия проект', 'Изпратете запитването', 'Вашето съобщение'], 'configurator' => ['Застроена площ', 'ориентировъчна оценка', 'самостоятелен монтаж']],
        ];
        foreach ($expect as $locale => $pages) {
            foreach ($pages as $page => $strings) {
                $text = $this->visibleText($this->get(Urls::system($page, $locale))->assertOk()->getContent());
                foreach ($strings as $s) {
                    $this->assertStringContainsString($s, $text, "[{$locale}] {$page}");
                }
            }
        }
    }

    public function test_generic_rate_never_reaches_translated_pages(): void
    {
        $this->publishAll();
        foreach (['en', 'fr', 'bg'] as $l) {
            $html = $this->get(Urls::system('configurator', $l))->assertOk()->getContent();
            $this->assertDoesNotMatchRegularExpression('/\b375\b|37500/', $html);
        }
    }

    public static function validationMessages(): array
    {
        return [
            'en' => ['en', 'Enter your name, so we know who we are replying to.', 'Tick the box to confirm you have read the personal data notice.'],
            'fr' => ['fr', 'Indiquez votre nom, afin que nous sachions à qui répondre.', 'Cochez la case pour confirmer que vous avez lu l’information relative aux données personnelles.'],
            'bg' => ['bg', 'Въведете името си, за да знаем на кого отговаряме.', 'Отбележете, че сте прочели информацията за личните данни.'],
        ];
    }

    #[DataProvider('validationMessages')]
    public function test_public_form_validation_answers_in_the_page_language(string $locale, string $name, string $privacy): void
    {
        $this->publishAll();
        $contact = Urls::system('contact', $locale);

        $this->from($contact)
            ->post("/{$locale}/cerere/", ['form' => 'contact', 'locale' => $locale, 'email' => 'nu-este-email', 'idempotency_key' => str_repeat('a', 20)])
            ->assertRedirect()
            ->assertSessionHasErrors(['name' => $name, 'privacy' => $privacy]);

        $errors = implode(' ', session('errors')->all());
        $this->assertDoesNotMatchRegularExpression('/Scrie|Bifează|Lasă|Câmpul|The .* field/u', $locale === 'en' ? str_replace('The ', '', $errors) : $errors);
        $this->assertSame(0, Lead::count());

        // pagina reafișată arată mesajele în aceeași limbă
        $this->followingRedirects()->from($contact)
            ->post("/{$locale}/cerere/", ['form' => 'contact', 'locale' => $locale, 'idempotency_key' => str_repeat('b', 20)])
            ->assertOk()->assertSee($name);
    }

    public function test_framework_validation_lines_are_localised(): void
    {
        foreach (['ro' => 'Câmpul nume este obligatoriu.', 'en' => 'The name field is required.', 'fr' => 'Le champ nom est obligatoire.', 'bg' => 'Полето име е задължително.'] as $locale => $expected) {
            app()->setLocale($locale);
            $v = validator(['name' => ''], ['name' => 'required']);
            $this->assertSame($expected, $v->errors()->first('name'));
        }
        app()->setLocale('ro');
    }

    public static function mails(): array
    {
        return [
            'en' => ['en', 'We have recorded your PODREG request', 'Hello, Ion Test.', 'A PODREG consultant will contact you'],
            'fr' => ['fr', 'Nous avons enregistré votre demande PODREG', 'Bonjour Ion Test,', 'Un conseiller PODREG vous contactera'],
            'bg' => ['bg', 'Регистрирахме Вашето запитване към PODREG', 'Здравейте, Ion Test.', 'Консултант на PODREG ще се свърже с Вас'],
        ];
    }

    #[DataProvider('mails')]
    public function test_confirmation_mail_is_rendered_in_the_request_language(string $locale, string $subject, string $greeting, string $body): void
    {
        $this->publishAll();
        $this->postJson('/api/leads', $this->leadPayload(['locale' => $locale]))->assertCreated();

        $lead = Lead::firstOrFail();
        $this->assertSame($locale, $lead->locale);
        $message = OutboxMessage::where('type', 'lead.client_confirmation')->firstOrFail();
        $this->assertSame($locale, $message->locale);

        // exact ca Outbox::processDue(): Mail::to()->locale($m->locale)
        $mail = (new OutboxMail($message))->locale($message->locale);
        $html = $mail->render();
        app()->setLocale($locale);
        $envelope = (new OutboxMail($message))->envelope();
        app()->setLocale('ro');

        $this->assertStringContainsString($subject, $envelope->subject);
        $this->assertStringContainsString($lead->reference, $envelope->subject);
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5);
        $this->assertStringContainsString($greeting, $text);
        $this->assertStringContainsString($body, $text);
        $this->assertStringContainsString($lead->reference, $text);
        foreach (['Bună ziua', 'Am înregistrat', 'Referința solicitării', 'Un consultant PODREG te va contacta'] as $ro) {
            $this->assertStringNotContainsString($ro, $text);
        }
        if ($locale === 'bg') {
            $this->assertMatchesRegularExpression('/\p{Cyrillic}{4,}/u', $text);
        }
    }

    private function publishPoianaInEnglish(): CatalogItem
    {
        $item = $this->item('poiana-marului');
        $item->update(['slug' => ['ro' => 'poiana-marului', 'en' => 'poiana-marului-cabin'], 'title' => ['ro' => 'Cabana Poiana Mărului', 'en' => 'Poiana Mărului Cabin'], 'published_locales' => ['ro', 'en']]);
        Category::where('code', 'cabane-case')->firstOrFail()->update(['slug' => ['ro' => 'cabane-case-lemn', 'en' => 'log-cabins'], 'title' => ['ro' => 'Cabane și case din lemn', 'en' => 'Log cabins and houses'], 'published_locales' => ['ro', 'en']]);
        ItemPresenter::flush();
        Nav::flush();

        return $item->fresh();
    }

    public function test_model_page_interface_is_english_and_keeps_the_toponym(): void
    {
        $this->publishAll();
        $this->publishPoianaInEnglish();

        $text = $this->visibleText($this->get('/en/log-cabins/poiana-marului-cabin/')->assertOk()->getContent());
        $this->assertStringContainsString('Poiana Mărului', $text);
        $this->assertStringNotContainsStringIgnoringCase('Mărului Meadow', $text);
        $this->assertStringContainsString('excl. VAT', $text);
        $this->assertStringContainsString('Built footprint area', $text);
        foreach (['Necesită ofertă', 'fără TVA', 'Trimite', 'Nume și prenume', 'Suprafață construită', 'Fișa tehnică', 'Tip construcție', 'Stadiu livrare', 'Cere o ofertă', 'Kit pentru automontaj'] as $ro) {
            $this->assertDoesNotMatchRegularExpression('/(?<![\p{L}])'.preg_quote($ro, '/').'(?![\p{L}])/u', $text, "Text românesc „{$ro}” pe pagina modelului EN");
        }
    }

    public function test_model_estimate_mail_keeps_the_firm_conditions_in_english(): void
    {
        $this->publishAll();
        $item = $this->publishPoianaInEnglish();
        $quote = $this->postJson('/api/quote', ['item_id' => $item->id, 'locale' => 'en'])->assertOk()->json();
        $this->postJson('/api/leads', $this->leadPayload(['locale' => 'en', 'form' => 'model', 'intent' => 'send_quote', 'item_id' => $item->id, 'price_hash' => $quote['price_hash']]))->assertCreated();

        $message = OutboxMessage::where('type', 'lead.client_confirmation')->firstOrFail();
        $text = html_entity_decode(strip_tags((new OutboxMail($message))->locale('en')->render()), ENT_QUOTES | ENT_HTML5);

        $this->assertStringContainsString('Poiana Mărului Cabin', $text);
        $this->assertStringContainsString('excl. VAT', $text);
        $this->assertStringContainsString('Transport and on-site assembly are calculated separately.', $text);
        $this->assertStringContainsString('is not a contractual quotation', $text);
        $this->assertStringNotContainsString('fără TVA', $text);
    }
}
