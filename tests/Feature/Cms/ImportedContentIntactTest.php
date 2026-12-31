<?php

namespace Tests\Feature\Cms;

use App\Domain\Cms\BlockRegistry;
use App\Domain\Cms\HtmlSanitizer;
use App\Domain\Cms\RevisionService;
use App\Filament\Resources\Cms\CatalogItems\Pages\EditCatalogItem;
use App\Filament\Resources\Cms\CatalogItems\RelationManagers\PricesRelationManager;
use App\Filament\Resources\Cms\Pages\Pages\EditPage;
use App\Models\Page;
use App\Models\Revision;
use Filament\Schemas\Components\Text;
use Livewire\Livewire;

/** Owner's rule: "pune datele identic cum sunt pe site" — the CMS shows and saves imported content without altering it. */
class ImportedContentIntactTest extends CmsTestCase
{
    /** markup as it comes from the old WordPress site */
    private const WP_HTML = '<h2 class="wp-block-heading" id="cabana">Cabană din lemn masiv – 114 m²</h2>'."\n"
        .'<p>Structură din <strong>lemn rotund</strong> Ø&nbsp;24&nbsp;cm, îmbinări „coadă de rândunică”. Preț de la 56.960 € + TVA &amp; transport; 2 &lt; 3.</p>'."\n"
        .'<figure class="wp-block-image size-large"><img decoding="async" width="1024" height="768" src="https://podreg.ro/wp-content/uploads/2023/05/cabana-1024x768.jpg" alt="Cabană în Poiana Mărului" class="wp-image-123" srcset="https://podreg.ro/wp-content/uploads/2023/05/cabana-1024x768.jpg 1024w, https://podreg.ro/wp-content/uploads/2023/05/cabana-300x225.jpg 300w" sizes="(max-width: 1024px) 100vw, 1024px" /><figcaption class="wp-element-caption">Vara 2023</figcaption></figure>'."\n"
        .'<figure class="wp-block-table"><table class="has-fixed-layout"><thead><tr><th>Element</th><th>Valoare</th></tr></thead><tbody><tr><td>Suprafață construită</td><td>114 m²</td></tr><tr><td colspan="2">Terasă opțională 30 m²</td></tr></tbody></table></figure>'."\n"
        .'<ul class="wp-block-list"><li>Tâmplărie <em>termopan</em></li><li>Acoperiș, jgheaburi<br />și burlane</li></ul>'."\n"
        .'<ol start="3"><li>Șapte</li></ol>'."\n"
        .'<p class="has-text-align-center" style="text-align:center"><a href="https://podreg.ro/contact/">Cere ofertă</a> · <a href="tel:+40700000000">Sună</a> · <a href="https://www.facebook.com/podreg" target="_blank" rel="noreferrer noopener">Facebook</a></p>';

    public function test_sanitizer_returns_legitimate_imported_markup_byte_for_byte(): void
    {
        $this->assertSame(self::WP_HTML, HtmlSanitizer::clean(self::WP_HTML));
        $this->assertSame(self::WP_HTML, HtmlSanitizer::clean(HtmlSanitizer::clean(self::WP_HTML)), 'idempotent');
        // what the importer itself writes (escaped quotes) must survive as well
        $imported = '<p>Case din lemn &quot;la cheie&quot; &amp; cabane — &#039;Poiana Mărului&#039;.</p><p><strong>Prețuri:</strong> de la 44,875 EUR</p>';
        $this->assertSame($imported, HtmlSanitizer::clean($imported));
        // plain-text fields keep diacritics, quotes and ampersands
        $this->assertSame('Căsuțe „Tiny House” & cabane – 23 m² (preț 11.700 €)', HtmlSanitizer::text('Căsuțe „Tiny House” & cabane – 23 m² (preț 11.700 €)'));

        // …but one dangerous thing inside the same markup is still removed, and only that
        $dirty = str_replace('<ol start="3">', '<script>alert(1)</script><ol start="3" onclick="x()">', self::WP_HTML);
        $clean = HtmlSanitizer::clean($dirty);
        $this->assertStringNotContainsString('script', $clean);
        $this->assertStringNotContainsString('onclick', $clean);
        foreach (['Ø', '„coadă de rândunică”', 'class="wp-block-table"', '<td colspan="2">Terasă opțională 30 m²</td>', 'srcset="https://podreg.ro/wp-content/uploads/2023/05/cabana-1024x768.jpg 1024w,',
            'href="tel:+40700000000"', '<ol start="3">', 'rel="noreferrer noopener"', 'id="cabana"', 'style="text-align:center"'] as $kept) {
            $this->assertStringContainsString($kept, $clean);
        }
        // ambiguous / hostile markup is never passed through untouched
        foreach (['<p title="a>b"><img src=x onerror=alert(1)>', '<p><!-- x --><a href="java&#115;cript:alert(1)">x</a></p>', '<p style="position:fixed;inset:0">x</p>',
            '<img src="x" srcset="javascript:alert(1) 1x">', '<p id="__root">x</p>'] as $bad) {
            $out = HtmlSanitizer::clean($bad);
            $this->assertNotSame($bad, $out);
            $this->assertDoesNotMatchRegularExpression('/onerror|javascript|position|<!--|__root/i', $out);
        }
    }

    public function test_opening_and_saving_a_model_does_not_alter_the_imported_description(): void
    {
        $item = $this->item(['title' => ['ro' => 'Cabana „Poiana Mărului” & terasă'], 'description' => ['ro' => self::WP_HTML], 'summary' => ['ro' => 'Rezumat cu „ghilimele” & diacritice: ăîâșț'],
            'includes' => ['ro' => ['Structură & acoperiș', 'Tâmplărie „termopan”']]]);
        $this->actingAs($this->editor);

        // save without touching anything
        Livewire::test(EditCatalogItem::class, ['record' => $item->getRouteKey()])->call('save')->assertHasNoFormErrors();
        $fresh = $item->fresh();
        $this->assertSame(self::WP_HTML, $fresh->description['ro']);
        $this->assertSame('Cabana „Poiana Mărului” & terasă', $fresh->title['ro']);
        $this->assertSame('Rezumat cu „ghilimele” & diacritice: ăîâșț', $fresh->summary['ro']);
        $this->assertSame(['Structură & acoperiș', 'Tâmplărie „termopan”'], $fresh->includes['ro']);

        // change something else: the description still stays exactly as imported
        Livewire::test(EditCatalogItem::class, ['record' => $item->getRouteKey()])
            ->fillForm(['summary' => ['ro' => 'Rezumat nou']])->call('save')->assertHasNoFormErrors();
        $this->assertSame(self::WP_HTML, $item->fresh()->description['ro']);
        $this->assertSame('Rezumat nou', $item->fresh()->summary['ro']);

        // a simple text (no tables/images) is edited visually and an untouched save keeps it identical too
        $simple = '<p>Text simplu cu <b>bold vechi</b>, <i>cursiv</i> &amp; <a href="/contact/">link</a>.</p><ul><li>unu</li><li>doi</li></ul>';
        $item->update(['description' => ['ro' => $simple]]);
        Livewire::test(EditCatalogItem::class, ['record' => $item->getRouteKey()])->call('save')->assertHasNoFormErrors();
        $this->assertSame($simple, $item->fresh()->description['ro']);
        // a real edit is of course saved
        Livewire::test(EditCatalogItem::class, ['record' => $item->getRouteKey()])
            ->fillForm(['description' => ['ro' => '<p>Text rescris.</p>']])->call('save')->assertHasNoFormErrors();
        $this->assertSame('<p>Text rescris.</p>', $item->fresh()->description['ro']);
    }

    public function test_blocks_written_by_the_import_are_understood_and_never_lost(): void
    {
        $imported = [
            ['type' => 'rich_text', 'heading' => ['level' => 1, 'text' => 'Case din lemn & cabane'], 'html' => '<p>Text &quot;original&quot; cu <strong>diacritice</strong>: ăîâșț.</p><ul><li>unu</li></ul>'],
            ['type' => 'specs_table', 'rows' => [['Suprafață', '114 m²'], ['Preț', 'de la 56.960 EUR']]],
            ['type' => 'specs_table', 'rows' => [['Model', 'Suprafață', 'Preț'], ['A', '20 m²', '4.100 EUR']]],
            ['type' => 'price_note', 'raw' => '44,875 EUR', 'amount_minor' => null, 'ambiguity' => 'thousands_or_decimal'],
            ['type' => 'faq', 'items' => [['question' => 'Livrați în țară?', 'answer' => '<p>Da.</p>']]],
            ['type' => 'cta', 'label' => 'Cere ofertă', 'url' => '/contact/', 'raw_href' => 'https://podreg.ro/contact/'],
            ['type' => 'cta', 'form' => true, 'label' => 'Formular', 'form_id' => 'wpforms-12'],
            ['type' => 'embed', 'provider' => 'www.youtube.com', 'src' => 'https://www.youtube.com/embed/dQw4w9WgXcQ', 'via' => 'iframe', 'title' => null],
            ['type' => 'embed', 'provider' => 'www.google.com', 'src' => 'https://www.google.com/maps/embed?pb=1', 'via' => 'iframe', 'title' => 'Hartă'],
            ['type' => 'gallery', 'layout' => 'grid', 'images' => [['media_key' => 'a.jpg', 'url' => 'https://podreg.ro/a.jpg', 'alt' => 'A', 'caption' => null, 'media_id' => null]]],
            ['type' => 'ceva_nou', 'x' => 1],
        ];
        $blocks = BlockRegistry::normalize($imported);

        $this->assertCount(count($imported), $blocks, 'no imported block disappears');
        $this->assertSame(array_values($imported), array_column($blocks, 'source'), 'the imported block is kept verbatim');
        $this->assertSame('<h2>Case din lemn &amp; cabane</h2><p>Text &quot;original&quot; cu <strong>diacritice</strong>: ăîâșț.</p><ul><li>unu</li></ul>', $blocks[0]['data']['html']);
        $this->assertSame(['rows' => [['Suprafață', '114 m²'], ['Preț', 'de la 56.960 EUR']]], $blocks[1]['data']);
        $this->assertSame(['table', ['Model', 'Suprafață', 'Preț']], [$blocks[2]['type'], $blocks[2]['data']['rows'][0]], 'three columns are not squeezed into two');
        $this->assertSame('44,875 EUR', $blocks[3]['data']['text'], 'the price text exactly as on the site');
        $this->assertSame(['q' => 'Livrați în țară?', 'a' => '<p>Da.</p>'], $blocks[4]['data']['items'][0]);
        $this->assertSame(['Cere ofertă', '/contact/'], [$blocks[5]['data']['button_label'], $blocks[5]['data']['button_url']]);
        $this->assertSame(['form', 'contact'], [$blocks[6]['type'], $blocks[6]['data']['form']]);
        $this->assertSame(['youtube', true], [$blocks[7]['data']['provider'], $blocks[7]['enabled']]);
        $this->assertSame([false, false, false], [$blocks[8]['enabled'], $blocks[9]['enabled'], $blocks[10]['enabled']], 'what cannot be shown is switched off, not deleted');
        $this->assertSame($blocks, BlockRegistry::normalize($blocks), 'idempotent');

        // the editor opens the imported page, changes only the title and saves
        $page = Page::create(['code' => 'acasa', 'slug' => ['ro' => 'acasa'], 'title' => ['ro' => 'Acasă'], 'blocks' => ['ro' => $imported], 'source_key' => 'wp:/']);
        $this->actingAs($this->editor);
        Livewire::test(EditPage::class, ['record' => $page->getRouteKey()])
            ->fillForm(['title' => ['ro' => 'Acasă – PODREG']])->call('save')->assertHasNoFormErrors();
        $saved = $page->fresh()->blocks['ro'];
        $this->assertSame($blocks, $saved, 'saving stores exactly the converted blocks, with the imported originals inside');
        $this->assertSame('Acasă – PODREG', $page->fresh()->title['ro']);
        // the state before the first CMS save is in the history
        $this->assertSame($imported, $page->revisions()->where('kind', 'original')->firstOrFail()->data['blocks']['ro']);
    }

    public function test_original_and_proposals_written_by_the_import_restore_only_their_language_exactly(): void
    {
        $blocks = [['type' => 'rich_text', 'heading' => ['level' => 2, 'text' => 'Despre noi'], 'html' => '<p>Text original &amp; exact.</p>']];
        $page = Page::create(['code' => 'despre', 'slug' => ['ro' => 'despre-noi', 'en' => 'about'], 'title' => ['ro' => 'Despre noi', 'en' => 'About us'],
            'blocks' => ['ro' => $blocks, 'en' => [['type' => 'price_note', 'enabled' => true, 'data' => ['text' => 'EN note']]]], 'source_key' => 'wp:/despre-noi/']);
        $meta = ['source_url' => 'https://podreg.ro/despre-noi/', 'source_key' => 'wp:/despre-noi/', 'locale' => 'ro', 'extract_hash' => 'abc', 'h1' => ['Despre noi'], 'text' => 'Despre noi Text original & exact.'];
        $original = Revision::create(['revisable_type' => $page->getMorphClass(), 'revisable_id' => $page->id, 'kind' => 'original', 'status' => 'applied',
            'data' => $meta + ['title' => 'Despre noi', 'seo' => ['title' => 'Despre noi | PODREG', 'description' => 'Atelier de case din lemn.', 'canonical' => 'https://podreg.ro/despre-noi/'], 'blocks' => $blocks, 'prices' => []]]);
        $proposal = Revision::create(['revisable_type' => $page->getMorphClass(), 'revisable_id' => $page->id, 'kind' => 'editorial_proposal', 'status' => 'pending_review',
            'data' => $meta + ['title' => 'Despre noi', 'blocks' => $blocks, 'proposed' => ['slug' => 'despre-noi', 'title' => 'Despre PODREG', 'summary' => 'Rezumat nou de pe site',
                'blocks' => [['type' => 'rich_text', 'html' => '<p>Text nou de pe site.</p>']], 'seo' => ['title' => 'Despre PODREG']]]]);
        $service = app(RevisionService::class);
        $this->actingAs($this->editor);

        $service->approve($proposal);
        $page->refresh();
        $this->assertSame(['ro' => 'Despre PODREG', 'en' => 'About us'], $page->title);
        $this->assertSame('Rezumat nou de pe site', $page->summary['ro']);
        $this->assertSame('<p>Text nou de pe site.</p>', BlockRegistry::normalize($page->blocks['ro'])[0]['data']['html']);
        $this->assertSame('EN note', $page->blocks['en'][0]['data']['text'], 'other languages are not touched');

        $page->update(['title' => ['ro' => 'Rescris de mână', 'en' => 'About us'], 'blocks' => ['ro' => [], 'en' => $page->blocks['en']]]);
        $changes = collect($service->diffWithCurrent($original))->pluck('key')->all();
        $this->assertContains('title.ro', $changes);
        $this->assertNotContains('title.en', $changes);

        $service->restore($original);
        $page->refresh();
        $this->assertSame(['ro' => 'Despre noi', 'en' => 'About us'], $page->title);
        $this->assertSame($blocks, $page->blocks['ro'], 'the Romanian blocks are back exactly as imported');
        $this->assertSame('EN note', $page->blocks['en'][0]['data']['text']);
        $this->assertSame('despre-noi', $page->slug['ro']);
        $this->assertSame('Despre noi | PODREG', $page->seo['ro']['title']);
        $this->assertSame($meta['source_key'], $original->fresh()->data['source_key'], 'the original revision itself is never modified');
    }

    public function test_price_form_shows_the_exact_value_from_the_site_next_to_the_confirmed_amount(): void
    {
        $item = $this->item();
        $ambiguous = $item->prices()->create(['kind' => 'base', 'amount_minor' => null, 'currency' => 'EUR', 'vat_mode' => 'unknown', 'approval_status' => 'draft',
            'raw_source_value' => '44,875 EUR', 'ambiguity' => 'thousands_or_decimal', 'source' => 'https://podreg.ro/cabana/']);
        $clear = $item->prices()->create(['kind' => 'base', 'amount_minor' => 1170000, 'currency' => 'EUR', 'vat_mode' => 'excluded', 'approval_status' => 'draft', 'version' => 2,
            'raw_source_value' => 'de la 11.700 € + TVA', 'source' => 'https://podreg.ro/tiny-house-23/']);
        $this->actingAs($this->admin);
        $rm = Livewire::test(PricesRelationManager::class, ['ownerRecord' => $item, 'pageClass' => EditCatalogItem::class]);

        $rm->assertSee('de la 11.700 € + TVA')->assertSee('44,875 EUR');           // list
        // both price forms start with the note "Pe site scrie exact: …" (plain text, not an editable field)
        foreach ([PricesRelationManager::priceForm(rawSource: $clear->raw_source_value)[0], PricesRelationManager::rawSourceNote($ambiguous->raw_source_value)[0]] as $i => $note) {
            $this->assertInstanceOf(Text::class, $note);
            $this->assertStringContainsString('Pe site scrie exact', (string) $note->getContent());
            $this->assertStringContainsString($i === 0 ? 'de la 11.700 € + TVA' : '44,875 EUR', (string) $note->getContent());
        }
        $this->assertSame([], PricesRelationManager::rawSourceNote(null), 'no note for a price typed by hand');
        $rm->mountTableAction('revise', $clear)->assertTableActionDataSet(['amount' => '11700.00']);
        $rm->unmountTableAction();

        // confirming / revising never rewrites the string taken from the site
        $rm->callTableAction('revise', $clear, data: ['amount' => '11900', 'raw_source_value' => 'altceva'])->assertHasNoTableActionErrors();
        $this->assertSame('de la 11.700 € + TVA', $clear->fresh()->raw_source_value);
        $this->assertSame(1190000, $clear->fresh()->amount_minor);
    }
}
