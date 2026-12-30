<?php

namespace Tests\Feature\Cms;

use App\Filament\Pages\Cms\CompanySettings;
use App\Filament\Resources\Cms\Banners\Pages\ManageBanners;
use App\Filament\Resources\Cms\Categories\Pages\EditCategory;
use App\Filament\Resources\Cms\Faqs\Pages\ManageFaqs;
use App\Filament\Resources\Cms\Menus\Pages\ManageMenuItems;
use App\Filament\Resources\Cms\Reviews\Pages\ManageReviews;
use App\Models\Banner;
use App\Models\Faq;
use App\Models\MenuItem;
use App\Models\Page;
use App\Models\Review;
use App\Models\Setting;
use App\Support\Settings;
use Livewire\Livewire;

class OtherResourcesTest extends CmsTestCase
{
    public function test_review_needs_an_authentic_source_link_to_be_approved_and_has_no_rating(): void
    {
        $this->actingAs($this->editor);
        Livewire::test(ManageReviews::class)
            ->callAction('create', ['author_name' => 'Ion P.', 'body' => ['ro' => 'Lucrare făcută la timp.'], 'is_approved' => true])
            ->assertHasActionErrors(['source_url']);
        $this->assertSame(0, Review::count());

        Livewire::test(ManageReviews::class)
            ->callAction('create', ['author_name' => 'Ion P.', 'body' => ['ro' => 'Lucrare <b>făcută</b> la timp.'], 'is_approved' => true,
                'source_url' => 'https://www.facebook.com/podreg/reviews/1'])
            ->assertHasNoActionErrors();
        $review = Review::firstOrFail();
        $this->assertTrue($review->is_approved);
        $this->assertSame('Lucrare făcută la timp.', $review->body['ro']);
        $this->assertArrayNotHasKey('rating', $review->getAttributes());

        // removing the source while approved is refused too
        Livewire::test(ManageReviews::class)
            ->callTableAction('edit', $review, data: ['source_url' => null, 'is_approved' => true])
            ->assertHasTableActionErrors(['source_url']);
        $this->assertNotNull($review->fresh()->source_url);
    }

    public function test_faq_with_ai_approval_and_translator_limits(): void
    {
        $this->actingAs($this->editor);
        Livewire::test(ManageFaqs::class)
            ->callAction('create', ['question' => ['ro' => 'Livrați în Franța?'], 'answer' => ['ro' => '<p>Da.</p><script>x()</script>'], 'topic' => 'livrare',
                'is_active' => true, 'approved_for_ai' => true])
            ->assertHasNoActionErrors();
        $faq = Faq::firstOrFail();
        $this->assertSame('<p>Da.</p>', $faq->answer['ro']);
        $this->assertTrue($faq->approved_for_ai);
        $this->assertNull($faq->subject_type);

        $this->actingAs($this->translator);
        Livewire::test(ManageFaqs::class)
            ->assertActionHidden('create')
            ->assertTableActionHidden('delete', $faq)
            ->callTableAction('edit', $faq, data: ['question' => ['ro' => 'Schimbat', 'fr' => 'Livrez-vous en France ?'], 'answer' => ['fr' => '<p>Oui.</p>'], 'approved_for_ai' => false])
            ->assertHasNoTableActionErrors();
        $faq->refresh();
        $this->assertSame(['ro' => 'Livrați în Franța?', 'fr' => 'Livrez-vous en France ?'], $faq->question);
        $this->assertSame('<p>Oui.</p>', $faq->answer['fr']);
        $this->assertTrue($faq->approved_for_ai, 'a translator cannot change the AI approval');
    }

    public function test_menus_link_to_entities_or_urls_and_keep_their_order(): void
    {
        $page = Page::create(['code' => 'contact', 'slug' => ['ro' => 'contact'], 'title' => ['ro' => 'Contact']]);
        $this->actingAs($this->editor);
        Livewire::test(ManageMenuItems::class)
            ->callAction('create', ['menu' => 'main', 'link_type' => 'page', 'link_id' => $page->id, 'label' => ['ro' => 'Contact', 'en' => 'Contact us'], 'is_active' => true])
            ->assertHasNoActionErrors()
            ->callAction('create', ['menu' => 'main', 'link_type' => 'url', 'label' => ['ro' => 'Facebook'], 'url' => ['ro' => 'https://www.facebook.com/podreg'], 'is_active' => true])
            ->assertHasNoActionErrors()
            ->callAction('create', ['menu' => 'legal', 'link_type' => 'url', 'label' => ['ro' => 'Rău'], 'url' => ['ro' => 'javascript:alert(1)'], 'is_active' => true]);

        $items = MenuItem::orderBy('id')->get();
        $this->assertSame([1, 2], $items->where('menu', 'main')->pluck('position')->all());
        $this->assertTrue($items[0]->linkable->is($page));
        $this->assertNull($items[0]->url);
        $this->assertSame('https://www.facebook.com/podreg', $items[1]->url['ro']);
        $this->assertNull($items[1]->linkable_type);
        $this->assertEmpty($items[2]->url ?? [], 'javascript: URLs are dropped');

        Livewire::test(ManageMenuItems::class)->call('reorderTable', [(string) $items[1]->id, (string) $items[0]->id]);
        $this->assertSame([$items[1]->id, $items[0]->id], MenuItem::where('menu', 'main')->orderBy('position')->pluck('id')->all());
    }

    public function test_banner_cannot_be_shown_in_a_language_without_title(): void
    {
        $this->actingAs($this->editor);
        $data = ['placement' => 'top_bar', 'style' => 'campaign', 'title' => ['ro' => 'Campanie ianuarie'], 'is_active' => true];
        Livewire::test(ManageBanners::class)->callAction('create', $data + ['published_locales' => ['ro', 'en']])->assertHasActionErrors(['published_locales']);
        Livewire::test(ManageBanners::class)->callAction('create', $data + ['published_locales' => ['ro'], 'ends_at' => now()->addDay()->format('Y-m-d H:i')])->assertHasNoActionErrors();
        $this->assertSame(1, Banner::visible('top_bar', 'ro')->count());
        $this->assertSame(0, Banner::visible('top_bar', 'en')->count());
        $this->travel(2)->days();
        $this->assertSame(0, Banner::visible('top_bar', 'ro')->count(), 'expired');
    }

    public function test_company_settings_are_saved_in_settings_without_invented_defaults(): void
    {
        $this->actingAs($this->editor);
        $component = Livewire::test(CompanySettings::class);
        $this->assertNull($component->get('data.company.cui'), 'nothing is pre-filled');
        $this->assertNull($component->get('data.company.phone'));

        $component->fillForm([
            'company' => ['name' => 'PODREG', 'cui' => 'RO00000000', 'phone' => '+40 700 000 000', 'email' => 'contact@podreg.test',
                'schedule' => ['ro' => 'Luni–Vineri 8–16', 'en' => 'Mon–Fri 8–16'], 'social_urls' => [['url' => 'https://www.facebook.com/podreg']]],
            'site' => ['cta_label' => ['ro' => 'Cere ofertă'], 'cta_url' => '/contact/', 'footer_text' => ['ro' => 'Case din lemn masiv <script>x</script>']],
        ])->call('save')->assertHasNoFormErrors()->assertNotified('Date salvate');

        Settings::flush();
        $this->assertSame('RO00000000', setting('company.cui'));
        $this->assertSame(['ro' => 'Luni–Vineri 8–16', 'en' => 'Mon–Fri 8–16'], setting('company.schedule'));
        $this->assertSame(['https://www.facebook.com/podreg'], setting('company.social_urls'));
        $this->assertSame('Case din lemn masiv', setting('site.footer_text')['ro']);
        $this->assertSame('company', Setting::where('key', 'company.cui')->value('group'));
        $this->assertNull(setting('company.street'));

        // translator: only non-RO texts
        $this->actingAs($this->translator);
        Livewire::test(CompanySettings::class)
            ->set('data.company.cui', 'RO99999999')
            ->set('data.company.schedule.ro', 'Schimbat')
            ->set('data.company.schedule.fr', 'Lun–Ven 8–16')
            ->call('save')->assertHasNoErrors()->tap(fn ($c) => dump($c->effects['html'] ?? null ? 'html' : 'nohtml', \App\Models\Setting::where('key','company.schedule')->value('value')));
        Settings::flush();
        $this->assertSame('RO00000000', setting('company.cui'));
        $this->assertSame('Luni–Vineri 8–16', setting('company.schedule')['ro']);
        $this->assertSame('Lun–Ven 8–16', setting('company.schedule')['fr']);
    }

    public function test_category_cover_translation_and_publication(): void
    {
        $category = $this->category('scari');
        $this->actingAs($this->editor);
        Livewire::test(EditCategory::class, ['record' => $category->getRouteKey()])
            ->fillForm(['cover' => [$this->image('scari.jpg', 800, 600)], 'title' => ['en' => 'Interior wooden stairs'], 'summary' => ['ro' => 'Scări pe comandă.'],
                'seo' => ['ro' => ['title' => 'Scări interioare din lemn | PODREG', 'description' => 'Scări din lemn masiv.', 'noindex' => false]]])
            ->call('save')->assertHasNoFormErrors()
            ->callAction('publish', ['locales' => ['ro', 'en']]);
        $category->refresh();
        $this->assertSame('draft', $category->status, 'EN summary is missing');
        $this->assertSame('scari-interioare-lemn', $category->slug['ro'], 'legacy slug untouched');
        $this->assertSame('interior-wooden-stairs', $category->slug['en']);
        $this->assertSame(['title' => 'Scări interioare din lemn | PODREG', 'description' => 'Scări din lemn masiv.'], $category->seo['ro']);
        $this->assertCount(1, $category->media()->wherePivot('collection', 'hero')->get());
        $this->assertSame(1, $category->revisions()->where('kind', 'original')->count(), 'imported state kept before the first change');

        Livewire::test(EditCategory::class, ['record' => $category->getRouteKey()])->callAction('publish', ['locales' => ['ro']]);
        $this->assertSame('published', $category->fresh()->status);
    }
}
