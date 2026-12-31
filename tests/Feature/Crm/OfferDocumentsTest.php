<?php

namespace Tests\Feature\Crm;

use App\Domain\Crm\LeadIntake;
use App\Domain\Crm\LeadSubmission;
use App\Domain\Offers\Documents\OfferDocx;
use App\Domain\Offers\Documents\OfferPdf;
use App\Domain\Offers\Documents\OfferXlsx;
use App\Domain\Offers\OfferBuilder;
use App\Domain\Offers\OfferSender;
use App\Domain\Pricing\PricingService;
use App\Domain\Pricing\QuoteRecorder;
use App\Mail\OutboxMail;
use App\Models\Offer;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Calculation\Calculation;
use PhpOffice\PhpSpreadsheet\IOFactory as SheetIO;
use PhpOffice\PhpWord\IOFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Crm\Concerns\BuildsCrm;
use Tests\TestCase;

class OfferDocumentsTest extends TestCase
{
    use BuildsCrm, RefreshDatabase;

    private const GLYPHS = 'ăâîșț ÉÈÀÇ Български';

    protected function setUp(): void
    {
        parent::setUp();
        $this->isolatedDisk('local');
        Settings::set('company.name', 'PODREG', 'company');
        Settings::set('company.legal_name', 'PODREG TEST SRL', 'company');
        Settings::set('company.tax_id', 'RO00000000', 'company');
    }

    /** subtotal 15000.88; 5% discount 750.04; transport 300.00; base 14550.84; VAT 21% = 3055.6764 → 3055.68; total 17606.52 */
    private function fullOffer(string $locale): Offer
    {
        return $this->offer($this->standardLines() + [9 => ['description' => 'Linie cu diacritice: '.self::GLYPHS, 'qty' => '0', 'unit_price_minor' => 0]], [
            'locale' => $locale, 'vat_mode' => 'excluded', 'vat_rate_bp' => 2100, 'title' => 'Cabană '.self::GLYPHS,
            'meta' => ['financial_after' => 1, 'discount_type' => 'percent', 'discount_bp' => 500, 'transport_minor' => 30000, 'delivery_terms' => 'EXW Răstolița', 'payment_terms' => '30% / 60% / 10%', 'annexes' => ['Plan parter']],
            'notes' => 'Notă finală',
        ]);
    }

    public static function locales(): array
    {
        return [
            'ro' => ['ro', 'Ofertă tehnică și financiară', 'Pagina 1 din', '14.999,88', '17.606,52 EUR', 'Total cu TVA', 'TVA 21%', '12,5'],
            'en' => ['en', 'Technical and financial offer', 'Page 1 of', '14,999.88', '17,606.52 EUR', 'Total including VAT', 'VAT 21%', '12.5'],
            'fr' => ['fr', 'Offre technique et financière', 'Page 1 sur', '14 999,88', '17 606,52 EUR', 'Total TTC', 'TVA 21%', '12,5'],
            'bg' => ['bg', 'Техническа и финансова оферта', 'Страница 1 от', '14 999,88', '17 606,52 EUR', 'Общо с ДДС', 'ДДС 21%', '12,5'],
        ];
    }

    private function norm(string $s): string
    {
        return preg_replace('/[\x{00A0}\x{202F}\s]+/u', ' ', $s);
    }

    #[DataProvider('locales')]
    public function test_pdf_has_header_figures_pagination_and_all_alphabets(string $l, string $title, string $page, string $sub, string $total, string $grossLabel, string $vatLabel, string $qty): void
    {
        $offer = $this->fullOffer($l);
        $this->assertSame(1500088, $offer->subtotal_minor);
        $this->assertSame(1760652, $offer->total_minor);

        $bytes = app(OfferPdf::class)->render($offer);
        $this->assertStringStartsWith('%PDF-', $bytes);
        $this->assertGreaterThan(8000, strlen($bytes));
        $this->assertGreaterThan(0, $this->pdfPages($bytes));
        $text = $this->norm($this->pdfText($bytes));
        $this->assertGreaterThan(800, mb_strlen($text), 'PDF-ul nu trebuie să fie gol');

        foreach (['PODREG', 'PODREG TEST SRL', 'RO00000000', $title, $offer->number, 'Ștefan Brânză', 'Târgu Mureș', $page, $grossLabel, $vatLabel, $total, 'EXW Răstolița', 'Plan parter', 'Notă finală'] as $needle) {
            $this->assertStringContainsString($needle, $text, "Lipsește din PDF [{$l}]: {$needle}");
        }
        foreach (['ăâîșț', 'ÉÈÀÇ', 'Български'] as $glyphs) {
            $this->assertStringContainsString($glyphs, $text, "Diacritice/chirilice lipsă în PDF [{$l}]");
        }
        // figures: line 12.5 × 199.99 = 2 499,88; subtotal; discount; VAT; unticked optional present but not added
        $figures = ['ro' => ['2.499,88', '15.000,88', '750,04', '3.055,68', '3.000,00'], 'en' => ['2,499.88', '15,000.88', '750.04', '3,055.68', '3,000.00'],
            'fr' => ['2 499,88', '15 000,88', '750,04', '3 055,68', '3 000,00'], 'bg' => ['2 499,88', '15 000,88', '750,04', '3 055,68', '3 000,00']][$l];
        foreach ($figures as $f) {
            $this->assertStringContainsString($f, $text, "Cifră lipsă în PDF [{$l}]: {$f}");
        }
        $this->assertStringContainsString($qty, $text);
        $this->assertStringNotContainsString('120,00', $text); // internal unit cost of line 1
        $this->assertStringNotContainsString('7.000,00', $text);
    }

    public function test_long_offer_paginates_with_x_of_y_on_every_page(): void
    {
        $lines = [];
        for ($i = 1; $i <= 90; $i++) {
            $lines[] = ['code' => 'L'.$i, 'description' => "Element constructiv numărul {$i} cu descriere mai lungă pentru rânduri", 'unit' => 'buc', 'qty' => '1', 'unit_price_minor' => 10000];
        }
        $bytes = app(OfferPdf::class)->render($this->offer($lines));
        $pages = $this->pdfPages($bytes);
        $this->assertGreaterThanOrEqual(3, $pages);
        $text = $this->norm($this->pdfText($bytes));
        for ($p = 1; $p <= $pages; $p++) {
            $this->assertStringContainsString("Pagina {$p} din {$pages}", $text);
        }
        $this->assertStringContainsString('9.000,00 EUR', $text);
    }

    #[DataProvider('locales')]
    public function test_docx_is_editable_and_carries_the_same_figures(string $l, string $title, string $page, string $sub, string $total, string $grossLabel, string $vatLabel, string ...$unused): void
    {
        $bytes = app(OfferDocx::class)->render($this->fullOffer($l));
        $f = tempnam(sys_get_temp_dir(), 'docx');
        file_put_contents($f, $bytes);
        $zip = new \ZipArchive;
        $this->assertTrue($zip->open($f) === true, 'DOCX invalid');
        $xml = $zip->getFromName('word/document.xml');
        $footer = '';
        for ($i = 0; $i < $zip->numFiles; $i++) {
            if (str_starts_with($zip->getNameIndex($i), 'word/footer')) {
                $footer .= $zip->getFromIndex($i);
            }
        }
        $zip->close();
        $text = $this->norm(html_entity_decode(strip_tags(str_replace('</w:p>', "\n", $xml)), ENT_QUOTES | ENT_XML1, 'UTF-8'));
        foreach ([$title, $total, $grossLabel, $vatLabel, 'Ștefan Brânză', 'ăâîșț', 'ÉÈÀÇ', 'Български', 'EXW Răstolița'] as $needle) {
            $this->assertStringContainsString($needle, $text, "Lipsește din DOCX [{$l}]: {$needle}");
        }
        $this->assertStringContainsString('<w:tbl>', $xml); // real, editable Word tables
        $this->assertStringContainsString('PAGE', $footer);
        $this->assertStringContainsString('NUMPAGES', $footer);
        // reopen with PhpWord: the file is a valid, editable document
        $doc = IOFactory::load($f);
        $this->assertGreaterThan(0, count($doc->getSections()[0]->getElements()));
        @unlink($f);
    }

    #[DataProvider('locales')]
    public function test_xlsx_totals_are_formulas_that_recompute_to_the_stored_total(string $l, string $title, string $page, string $sub, string $total, string $grossLabel, string ...$unused): void
    {
        $offer = $this->fullOffer($l);
        $f = tempnam(sys_get_temp_dir(), 'xlsx').'.xlsx';
        file_put_contents($f, app(OfferXlsx::class)->render($offer));
        $book = SheetIO::load($f);
        $s = $book->getActiveSheet();
        $cell = fn (string $name) => $s->getCell(str_replace('$', '', $book->getNamedRange($name)->getValue()));

        $this->assertStringStartsWith('=SUM(', (string) $cell('OFFER_SUBTOTAL')->getValue());
        $this->assertStringStartsWith('=', (string) $cell('OFFER_TOTAL')->getValue());
        $this->assertEqualsWithDelta(15000.88, $cell('OFFER_SUBTOTAL')->getCalculatedValue(), 0.0001);
        $this->assertEqualsWithDelta(17606.52, $cell('OFFER_TOTAL')->getCalculatedValue(), 0.0001);
        $this->assertEqualsWithDelta(17606.52, $cell('OFFER_STORED_TOTAL')->getCalculatedValue(), 0.0001);
        $this->assertEqualsWithDelta(0.0, $cell('OFFER_CONTROL_DIFF')->getCalculatedValue(), 0.00001); // control cell

        // every line value is qty × price as a formula; the unticked optional line is NOT inside the SUM
        $formulas = [];
        foreach ($s->getRowIterator(8) as $row) {
            $v = (string) $s->getCell('G'.$row->getRowIndex())->getValue();
            if (str_starts_with($v, '=ROUND(E')) {
                $formulas[$row->getRowIndex()] = $s->getCell('G'.$row->getRowIndex())->getCalculatedValue();
            }
        }
        $this->assertCount(5, $formulas);
        $this->assertEqualsWithDelta(2499.88, array_values($formulas)[0], 0.0001);
        $this->assertEqualsWithDelta(15000.88 + 3000.00, array_sum($formulas), 0.0001); // lines incl. the optional one
        $labels = implode('|', array_map(fn ($r) => (string) $s->getCell('F'.$r)->getValue(), range(8, $s->getHighestRow())));
        $this->assertStringContainsString($grossLabel, $labels);
        $this->assertStringContainsString('Български', (string) $s->getCell('A2')->getValue().implode('', array_map(fn ($r) => (string) $s->getCell('C'.$r)->getValue(), range(8, $s->getHighestRow()))));

        // tamper with a quantity → the control difference becomes visible (totals really are verifiable)
        $first = array_key_first($formulas);
        $s->setCellValue('E'.$first, 13.5);
        Calculation::getInstance($book)->clearCalculationCache();
        $this->assertNotEqualsWithDelta(0.0, $cell('OFFER_CONTROL_DIFF')->getCalculatedValue(), 0.001);
        $book->disconnectWorksheets();
        @unlink($f);
    }

    public function test_included_vat_and_unknown_vat_render_correct_summary_rows(): void
    {
        $inc = $this->offer([['description' => 'Kit', 'qty' => '1', 'unit_price_minor' => 1210000]], ['vat_mode' => 'included', 'vat_rate_bp' => 2100]);
        $t = $this->norm($this->pdfText(app(OfferPdf::class)->render($inc)));
        $this->assertStringContainsString('Total cu TVA 12.100,00 EUR', $t);
        $this->assertStringContainsString('din care TVA 21% 2.100,00 EUR', $t);
        $this->assertStringNotContainsString('14.641', $t); // 12100 × 1.21 would be double taxation

        $unk = $this->offer([['description' => 'Kit', 'qty' => '1', 'unit_price_minor' => 500000]], ['vat_mode' => 'unknown']);
        $t = $this->norm($this->pdfText(app(OfferPdf::class)->render($unk)));
        $this->assertStringContainsString('Regimul TVA se confirmă la contractare', $t);
        $this->assertStringNotContainsString('TVA 21', $t);
    }

    public function test_sent_offer_documents_come_from_the_frozen_snapshot(): void
    {
        $offer = $this->fullOffer('ro');
        app(OfferSender::class)->send($offer);
        Settings::set('company.legal_name', 'ALTĂ FIRMĂ SRL', 'company'); // later changes must not rewrite history
        $t = $this->norm($this->pdfText(app(OfferPdf::class)->render($offer->fresh())));
        $this->assertStringContainsString('PODREG TEST SRL', $t);
        $this->assertStringNotContainsString('ALTĂ FIRMĂ', $t);
    }

    #[DataProvider('locales')]
    public function test_offer_email_is_localized(string $l, string $title, string $page, string $sub, string $total, string ...$unused): void
    {
        $offer = $this->fullOffer($l);
        $m = app(OfferSender::class)->send($offer);
        $this->assertSame($l, $m->locale);
        app()->setLocale($l);
        $mail = new OutboxMail($m);
        $html = $this->norm($mail->render());
        $expect = ['ro' => ['Oferta PODREG', 'Deschide oferta', 'nu reprezintă semnarea contractului'], 'en' => ['PODREG offer', 'Open the offer', 'is not the signing of the contract'],
            'fr' => ['Offre PODREG', 'Ouvrir l’offre', 'ne vaut pas signature du contrat'], 'bg' => ['Оферта PODREG', 'Отвори офертата', 'не представлява подписване на договор']][$l];
        $this->assertStringContainsString($expect[0], $mail->envelope()->subject);
        $this->assertStringContainsString($expect[1], $html);
        $this->assertStringContainsString($expect[2], $html);
        $this->assertStringContainsString($total, $html);
        app()->setLocale('ro');
    }

    /** QA M1: e-mailul arată aceleași trei cifre ca PDF-ul (fără TVA, TVA, cu TVA), fără nota „Prețurile nu includ TVA” sub totalul brut. */
    public function test_offer_email_shows_net_vat_and_gross_exactly_like_the_pdf(): void
    {
        $offer = $this->fullOffer('ro');
        $m = app(OfferSender::class)->send($offer);
        $html = $this->norm((new OutboxMail($m))->render());
        $text = $this->norm(html_entity_decode(strip_tags($html)));
        $pdf = $this->norm($this->pdfText(Storage::disk('local')->get($m->payload['attachments'][0]['path'])));
        foreach (['Total fără TVA 14.550,84 EUR', 'TVA 21% 3.055,68 EUR', 'Total cu TVA 17.606,52 EUR'] as $row) {
            $this->assertStringContainsString($row, $text, 'e-mail');
            $this->assertStringContainsString($row, $pdf, 'PDF');
        }
        $this->assertStringNotContainsString('Prețurile nu includ TVA', $text);

        // cifrele vin din snapshotul înghețat: o modificare ulterioară a rândului din bază nu schimbă e-mailul
        Offer::whereKey($offer->id)->update(['total_minor' => 1, 'vat_minor' => 1, 'vat_rate_bp' => 900]);
        $again = $this->norm(html_entity_decode(strip_tags((new OutboxMail($m->fresh()))->render())));
        $this->assertStringContainsString('Total cu TVA 17.606,52 EUR', $again);
        $this->assertStringContainsString('TVA 21% 3.055,68 EUR', $again);
    }

    public function test_offer_email_without_a_vat_figure_keeps_one_total_and_the_vat_note(): void
    {
        $offer = $this->offer($this->standardLines(), ['locale' => 'ro', 'vat_mode' => 'unknown', 'vat_rate_bp' => null]);
        $m = app(OfferSender::class)->send($offer);
        $text = $this->norm(html_entity_decode(strip_tags((new OutboxMail($m))->render())));
        $this->assertStringContainsString('Regimul TVA se confirmă la contractare', $text);
        $this->assertStringNotContainsString('Total cu TVA', $text);
        $this->assertStringNotContainsString('Total fără TVA', $text);
    }

    public function test_quick_orientative_quote_pdf_from_lead_snapshot_can_be_sent_locally_without_the_rate(): void
    {
        config(['podreg.pricing.generic_test_mode' => true]);
        $quote = app(QuoteRecorder::class)->record(app(PricingService::class)->quoteGeneric('80'), null, 'ro');
        $lead = app(LeadIntake::class)->submit(new LeadSubmission(source: 'configurator', name: 'Ioana Popa', email: 'ioana@example.test', phone: '0752000222', quoteId: $quote->id, sqm: '80', idempotencyKey: 'q80'));
        $offer = app(OfferBuilder::class)->createFromLead($lead, null, 'quick_quote');
        $m = app(OfferSender::class)->send($offer);
        $pdf = Storage::disk('local')->get($m->payload['attachments'][0]['path']);
        $t = $this->norm($this->pdfText($pdf));
        $this->assertStringContainsString('Deviz rapid orientativ', $t);
        $this->assertStringContainsString('Nu reprezintă ofertă contractuală', $t);
        $this->assertStringContainsString('30.000,00 EUR', $t);
        $this->assertStringContainsString('80 m²', $t);
        $this->assertDoesNotMatchRegularExpression('/(?<![\\d.,])375(?:[.,]00)?(?![\\d.,])\\s*(?:EUR|€|euro|\\/|pe m)|(?<!\\d)37500(?!\\d)/iu', $t); // tariful privat pe m² (nu un „375” întâmplător dintr-un token)
        $this->assertSame('Devizul orientativ PODREG '.$offer->number, $m->payload['subject']);
        $this->assertDoesNotMatchRegularExpression('/(?<![\\d.,])375(?:[.,]00)?(?![\\d.,])\\s*(?:EUR|€|euro|\\/|pe m)|(?<!\\d)37500(?!\\d)/iu', (new OutboxMail($m))->render()); // tariful privat pe m² (nu un „375” întâmplător dintr-un token)
    }

    public function test_file_downloads_require_login_and_ability(): void
    {
        $offer = $this->fullOffer('ro');
        $this->get("/admin/crm/oferte/{$offer->id}/pdf")->assertRedirect(); // guest → login
        $this->actingAs($this->staff('editor'))->get("/admin/crm/oferte/{$offer->id}/pdf")->assertForbidden();
        $sales = $this->staff('sales');
        $this->actingAs($sales)->get("/admin/crm/oferte/{$offer->id}/pdf")->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->actingAs($sales)->get("/admin/crm/oferte/{$offer->id}/docx")->assertOk();
        $this->actingAs($sales)->get("/admin/crm/oferte/{$offer->id}/xlsx")->assertOk();
        $this->assertNotSame(200, $this->actingAs($sales)->get("/admin/crm/oferte/{$offer->id}/exe")->status());
    }

    /** QA m16: liniile fără capitol, într-o ofertă cu capitole, stau sub „Alte articole” (nu sub un „Articole” care pare titlul întregului tabel). */
    public function test_lines_without_a_chapter_are_grouped_under_other_items(): void
    {
        $expected = ['ro' => 'Alte articole', 'en' => 'Other items', 'fr' => 'Autres articles', 'bg' => 'Други позиции'];
        foreach ($expected as $locale => $label) {
            $flat = Arr::dot(require lang_path("{$locale}/offers.php"));
            $this->assertSame([$label], array_values(array_filter($flat, fn ($k) => str_ends_with($k, 'general_chapter'), ARRAY_FILTER_USE_KEY)), $locale);
        }
    }
}
