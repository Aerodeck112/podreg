<?php

namespace Tests\Feature\Cms;

use App\Domain\Cms\MediaLibrary;
use App\Domain\Cms\PriceWorkflow;
use App\Domain\Cms\PublishChecklist;
use App\Domain\Cms\Publisher;
use App\Filament\Resources\Cms\CatalogItems\CatalogItemResource;
use App\Filament\Resources\Cms\CatalogItems\Pages\EditCatalogItem;
use App\Filament\Resources\Cms\Pages\Pages\EditPage;
use App\Http\Controllers\Cms\PreviewController;
use App\Models\AuditLog;
use App\Models\CatalogItem;
use App\Models\Page;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

class PublishingTest extends CmsTestCase
{
    public function test_publishing_a_locale_with_incomplete_translation_is_blocked(): void
    {
        $item = $this->item(['title' => ['ro' => 'Cabană', 'en' => 'Cabin'], 'slug' => ['ro' => 'cabana', 'en' => 'cabin'],
            'description' => ['ro' => '<p>Descriere</p>'], 'summary' => ['ro' => 'Rezumat']]);
        $publisher = app(Publisher::class);

        $this->assertSame([], $publisher->missing($item, 'ro'));
        $this->assertSame(['descrierea', 'rezumatul'], $publisher->missing($item, 'en'));
        $this->assertSame(['titlul', 'adresa (slug)', 'descrierea', 'rezumatul'], $publisher->missing($item, 'fr'));

        try {
            $publisher->publish($item, ['ro', 'en'], $this->editor);
            $this->fail('must refuse');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('Nu publicăm traduceri incomplete', implode(' ', $e->validator->errors()->all()));
            $this->assertStringContainsString('English', implode(' ', $e->validator->errors()->all()));
        }
        $this->assertSame('draft', $item->fresh()->status);
        $this->assertFalse(CatalogItem::publishedIn('ro')->exists(), 'nothing is published when one language fails');

        // an empty paragraph is not a description
        $item->update(['description' => ['ro' => '<p>Descriere</p>', 'en' => '<p> </p>'], 'summary' => ['ro' => 'Rezumat', 'en' => 'Summary']]);
        $this->assertSame(['descrierea'], $publisher->missing($item, 'en'));

        $item->update(['description' => ['ro' => '<p>Descriere</p>', 'en' => '<p>Description</p>']]);
        $publisher->publish($item, ['en', 'ro', 'xx'], $this->editor);
        $this->assertSame(['ro', 'en'], $item->fresh()->published_locales);
        $this->assertTrue(AuditLog::where('action', 'cms.published')->where('user_id', $this->editor->id)->exists());

        // unpublishing one language
        $this->actingAs($this->editor);
        Livewire::test(EditCatalogItem::class, ['record' => $item->getRouteKey()])->callAction('publish', ['locales' => ['ro']]);
        $this->assertSame(['ro'], $item->fresh()->published_locales);
        $this->assertFalse(CatalogItem::publishedIn('en')->exists());

        Livewire::test(EditCatalogItem::class, ['record' => $item->getRouteKey()])->callAction('unpublish');
        $this->assertSame('draft', $item->fresh()->status);
        $this->assertFalse(CatalogItem::publishedIn('ro')->exists());
    }

    public function test_duplicate_slug_in_the_same_category_blocks_publication(): void
    {
        $this->item(['slug' => ['ro' => 'cabana']]);
        $second = $this->item(['slug' => ['ro' => 'cabana']]);
        $this->assertStringContainsString('unică', implode(' ', app(Publisher::class)->missing($second, 'ro')));
    }

    public function test_scheduling_hides_the_model_until_publish_at_and_after_unpublish_at(): void
    {
        $item = $this->item();
        $this->actingAs($this->editor);
        Livewire::test(EditCatalogItem::class, ['record' => $item->getRouteKey()])
            ->fillForm(['publish_at' => now()->addDays(3)->format('Y-m-d H:i'), 'unpublish_at' => now()->addDays(10)->format('Y-m-d H:i')])
            ->call('save')->assertHasNoFormErrors()
            ->callAction('publish', ['locales' => ['ro']]);
        $item->refresh();
        $this->assertSame('published', $item->status);
        $this->assertNotNull($item->publish_at);
        $this->assertFalse(CatalogItem::publishedIn('ro')->whereKey($item->id)->exists(), 'scheduled for later');
        $this->assertFalse($item->isPublishedIn('ro'));

        $this->travel(4)->days();
        $this->assertTrue(CatalogItem::publishedIn('ro')->whereKey($item->id)->exists());
        $this->assertTrue($item->fresh()->isPublishedIn('ro'));
        $this->travel(7)->days();
        $this->assertFalse($item->fresh()->isPublishedIn('ro'), 'unpublish_at passed');
    }

    public function test_page_publishing_uses_the_same_rule(): void
    {
        $page = Page::create(['code' => 'contact', 'slug' => ['ro' => 'contact'], 'title' => ['ro' => 'Contact'],
            'blocks' => ['ro' => [['type' => 'form', 'enabled' => true, 'data' => ['form' => 'contact']]]]]);
        $this->actingAs($this->editor);
        Livewire::test(EditPage::class, ['record' => $page->getRouteKey()])->callAction('publish', ['locales' => ['ro', 'bg']]);
        $this->assertSame('draft', $page->fresh()->status);
        Livewire::test(EditPage::class, ['record' => $page->getRouteKey()])->callAction('publish', ['locales' => ['ro']]);
        $this->assertSame(['ro'], $page->fresh()->published_locales);
        $this->assertTrue(Page::publishedIn('ro')->exists());
        $this->assertFalse(Page::publishedIn('bg')->exists());
    }

    public function test_checklist_shows_what_is_missing(): void
    {
        $item = $this->item(['category_id' => null, 'price_display' => 'public', 'area_built_m2' => '80.00', 'levels' => 1,
            'spec_sources' => ['levels' => ['source' => 'plan']]]);
        $checklist = app(PublishChecklist::class);
        $rows = collect($checklist->for($item))->keyBy('key');
        $this->assertFalse($rows['category']['ok']);
        $this->assertFalse($rows['photos']['ok']);
        $this->assertFalse($rows['alt']['ok']);
        $this->assertFalse($rows['price']['ok']);
        $this->assertFalse($rows['sources']['ok']);
        $this->assertStringContainsString('Suprafață construită', $rows['sources']['hint']);
        $this->assertStringNotContainsString('Niveluri', $rows['sources']['hint']);
        $this->assertTrue($rows['locale_ro']['ok']);
        $this->assertFalse($checklist->ready($item));

        $this->actingAs($this->editor);
        $this->get(CatalogItemResource::getUrl('edit', ['record' => $item]))->assertOk()
            ->assertSee('Ce mai lipsește pentru publicare')->assertSee('Cel puțin o fotografie')->assertSee('Prețul nu este aprobat');

        // fix everything
        $library = app(MediaLibrary::class);
        $photo = $library->store($this->image('f.jpg', 400, 300));
        $library->attach($item, $photo, 'exterior');
        $video = $library->store($this->fakeMp4());
        $library->attach($item, $video, 'video');
        $this->assertFalse(collect($checklist->for($item))->keyBy('key')['poster']['ok']);
        $library->setPoster($video, $photo);
        $photo->setT('alt', 'ro', 'Fațadă')->save();
        $item->update(['category_id' => $this->category()->id, 'spec_sources' => ['levels' => ['source' => 'plan'], 'area_built_m2' => ['source' => 'plan']]]);
        $this->assertFalse($checklist->ready($item), 'price still not approved');
        $item->update(['price_display' => 'email_only']);
        $this->assertTrue($checklist->ready($item), 'explicit e-mail-only mode is accepted without a public price');
        $item->update(['price_display' => 'public']);
        $workflow = app(PriceWorkflow::class);
        $workflow->approve($workflow->draft($item, ['amount' => '100', 'currency' => 'EUR', 'source' => 's'], $this->editor), $this->admin);
        $this->assertTrue($checklist->ready($item));
        $this->assertFalse($checklist->ready($item, ['ro', 'fr']), 'French is not translated');
    }

    public function test_draft_preview_needs_a_valid_signature_and_is_never_indexed(): void
    {
        $item = $this->item(['title' => ['ro' => 'Model în lucru'], 'description' => ['ro' => '<p>Text ciornă</p>'],
            'blocks' => ['ro' => [
                ['type' => 'price_note', 'enabled' => true, 'data' => ['text' => 'Notă vizibilă']],
                ['type' => 'price_note', 'enabled' => false, 'data' => ['text' => 'Notă ascunsă']],
            ]]]);
        $url = PreviewController::url($item, 'ro');

        $this->get($url)->assertOk()->assertSee('Model în lucru')->assertSee('Text ciornă')->assertSee('Notă vizibilă')->assertDontSee('Notă ascunsă')
            ->assertSee('PREVIZUALIZARE')->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->get(PreviewController::url($item, 'en'))->assertOk()->assertSee('nu are încă titlu');
        $this->get(preg_replace('/signature=[0-9a-f]+/', 'signature=deadbeef', $url))->assertForbidden();
        $this->get(str_replace('/model/'.$item->id.'/', '/model/'.($item->id + 1).'/', $url))->assertForbidden();
        $this->travel(31)->minutes();
        $this->get($url)->assertForbidden();
    }
}
