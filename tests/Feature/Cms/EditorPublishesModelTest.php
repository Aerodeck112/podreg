<?php

namespace Tests\Feature\Cms;

use App\Domain\Cms\PublishChecklist;
use App\Domain\Cms\RevisionService;
use App\Filament\Resources\Cms\CatalogItems\Pages\CreateCatalogItem;
use App\Filament\Resources\Cms\CatalogItems\Pages\EditCatalogItem;
use App\Filament\Resources\Cms\CatalogItems\RelationManagers\PricesRelationManager;
use App\Filament\Support\RevisionsRelationManager;
use App\Models\AuditLog;
use App\Models\CatalogItem;
use App\Models\Media;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

/**
 * ACCEPTANCE (mandate §12, CMS row): an editor creates and translates a model with 10 photos, a video,
 * a plan, price, options and category without a developer; restoring a version is verified.
 */
class EditorPublishesModelTest extends CmsTestCase
{
    public function test_editor_creates_translates_and_publishes_a_model_and_restores_a_version(): void
    {
        // ── 1. Editor: "Adaugă model" wizard ─────────────────────────────────────────────
        $this->actingAs($this->editor);
        $exterior = array_map(fn ($i) => $this->image("exterior-{$i}.jpg"), range(1, 6));
        $interior = array_map(fn ($i) => $this->image("interior-{$i}.jpg", 1200, 900), range(1, 3));

        Livewire::test(CreateCatalogItem::class)
            ->fillForm([
                'template' => 'premium_project',
                'category_id' => $this->category('cabane-case')->id,
                'construction_type' => 'cabin',
                'delivery_stage' => 'executed_project',
                'title' => ['ro' => 'Cabana Valea Bradului'],
                'summary' => ['ro' => 'Cabană din lemn masiv cu terasă.'],
                'media_sets' => [
                    'hero' => [$this->image('hero.jpg', 2400, 1600)],
                    'exterior' => $exterior,
                    'interior' => $interior,
                    'plan' => [$this->image('plan-parter.png', 1400, 1000)],
                    'video' => [$this->fakeMp4('prezentare.mp4')],
                    'video_poster' => [$this->image('poster.jpg', 1280, 720)],
                ],
                'media_alt_default' => 'Cabana Valea Bradului din lemn masiv',
                'spec_source_default' => 'Plan arhitect 2025',
                'area_built_m2' => '96,5',
                'levels' => '2',
                'project_country' => 'RO',
                'description' => ['ro' => '<p>Cabană construită în atelierul din Răstolița.</p><script>alert(1)</script>'],
                'includes' => ['ro' => "Structura din lemn\nPremontaj în atelier"],
                'price_display' => 'public',
                'new_price' => ['amount' => '48500', 'currency' => 'EUR', 'vat_mode' => 'excluded', 'is_from' => true, 'delivery_terms' => 'EXW Răstolița', 'source' => 'Ofertă internă 2026'],
                'new_options' => [
                    ['title' => 'Terasă 20 m²', 'kind' => 'optional', 'is_structural' => false],
                    ['title' => 'Vreau să modific planul', 'kind' => 'optional', 'is_structural' => true],
                ],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $item = CatalogItem::where('code', 'cabana-valea-bradului')->firstOrFail();
        $this->assertSame('draft', $item->status);
        $this->assertSame([], $item->published_locales);
        $this->assertSame('cabana-valea-bradului', $item->t('slug', 'ro'));
        $this->assertSame('cabane-case-lemn/cabana-valea-bradului', $item->path_ro);
        $this->assertSame($this->category('cabane-case')->id, $item->category_id);
        $this->assertEqualsWithDelta(96.5, (float) $item->area_built_m2, 0.001);
        $this->assertNull($item->area_useful_m2, 'unknown figures stay NULL, never 0');
        $this->assertSame('Plan arhitect 2025', $item->spec_sources['area_built_m2']['source']);
        $this->assertSame('Plan arhitect 2025', $item->spec_sources['levels']['source']);
        $this->assertStringNotContainsString('script', $item->description['ro']);
        $this->assertSame(['Structura din lemn', 'Premontaj în atelier'], $item->includes['ro']);

        // 10 photos (1 hero + 6 exterior + 3 interior), 1 plan, 1 video with poster
        $media = $item->media()->get();
        $photos = $media->filter(fn ($m) => in_array($m->pivot->collection, ['hero', 'exterior', 'interior'], true));
        $this->assertCount(10, $photos);
        $this->assertCount(1, $media->filter(fn ($m) => $m->pivot->collection === 'plan'));
        $video = $media->first(fn ($m) => $m->pivot->collection === 'video');
        $this->assertNotNull($video);
        $this->assertSame('video/mp4', $video->mime);
        $this->assertNotNull($video->poster_media_id);
        foreach ($photos as $photo) {
            $this->assertNotEmpty($photo->t('alt', 'ro', false), 'every photo has alt text');
            Storage::disk('public')->assertExists($photo->path);
            $this->assertStringStartsWith('media/'.now()->format('Y/m').'/', $photo->path);
        }
        $hero = $media->first(fn ($m) => $m->pivot->collection === 'hero');
        $this->assertSame(2400, $hero->width);
        $this->assertSame(['480', 'webp_480', '960', 'webp_960', '1600', 'webp_1600'], array_map('strval', array_keys($hero->variants)));
        $this->assertSame([1, 2, 3, 4, 5, 6], $media->filter(fn ($m) => $m->pivot->collection === 'exterior')->pluck('pivot.position')->all());

        // options: structural change is forced to "necesită ofertă"
        $this->assertCount(2, $item->options);
        $this->assertSame('optional', $item->options[0]->kind);
        $this->assertSame('quote_required', $item->options[1]->kind);
        $this->assertTrue($item->options[1]->is_structural);

        // price is only a draft
        $price = $item->prices()->firstOrFail();
        $this->assertSame(4850000, $price->amount_minor);
        $this->assertSame('draft', $price->approval_status);
        $this->assertSame($this->editor->id, $price->author_id);
        $this->assertSame('not_approved', $price->blockReason());

        // ── 2. Editor cannot approve the price ────────────────────────────────────────────
        Livewire::test(PricesRelationManager::class, ['ownerRecord' => $item, 'pageClass' => EditCatalogItem::class])
            ->assertTableActionHidden('approve', $price);
        $this->assertSame('draft', $price->fresh()->approval_status);

        // ── 3. Admin approves it ──────────────────────────────────────────────────────────
        $this->actingAs($this->admin);
        Livewire::test(PricesRelationManager::class, ['ownerRecord' => $item, 'pageClass' => EditCatalogItem::class])
            ->callTableAction('approve', $price);
        $price->refresh();
        $this->assertSame('approved', $price->approval_status);
        $this->assertSame($this->admin->id, $price->approved_by);
        $this->assertNotNull($price->approved_at);
        $this->assertNull($price->blockReason());
        $this->assertTrue(AuditLog::where('action', 'price.approved')->where('subject_id', $price->id)->where('user_id', $this->admin->id)->exists());

        // ── 4. Editor: publishing EN is blocked while the translation is incomplete ───────
        $this->actingAs($this->editor);
        Livewire::test(EditCatalogItem::class, ['record' => $item->getRouteKey()])
            ->callAction('publish', ['locales' => ['ro', 'en']]);
        $this->assertSame('draft', $item->fresh()->status, 'incomplete EN translation blocks publication');

        // ── 5. Editor translates into EN and publishes RO + EN ────────────────────────────
        Livewire::test(EditCatalogItem::class, ['record' => $item->getRouteKey()])
            ->fillForm([
                'title' => ['en' => 'Valea Bradului Cabin'],
                'summary' => ['en' => 'Solid wood cabin with a terrace.'],
                'description' => ['en' => '<p>Cabin built in our Răstolița workshop.</p>'],
                'includes' => ['en' => "Timber structure\nWorkshop pre-assembly"],
            ])
            ->call('save')
            ->assertHasNoFormErrors()
            ->callAction('publish', ['locales' => ['ro', 'en']])
            ->assertHasNoActionErrors();

        $item->refresh();
        $this->assertSame('published', $item->status);
        $this->assertSame(['ro', 'en'], $item->published_locales);
        $this->assertSame('valea-bradului-cabin', $item->t('slug', 'en', false));
        $this->assertSame('Cabana Valea Bradului', $item->title['ro'], 'RO is untouched by the translation save');
        $this->assertTrue(CatalogItem::publishedIn('ro')->whereKey($item->id)->exists());
        $this->assertTrue(CatalogItem::publishedIn('en')->whereKey($item->id)->exists());
        $this->assertFalse(CatalogItem::publishedIn('fr')->whereKey($item->id)->exists());
        $this->assertTrue($item->isPublishedIn('en'));
        $this->assertTrue(app(PublishChecklist::class)->ready($item, ['ro', 'en']), json_encode(app(PublishChecklist::class)->for($item, ['ro', 'en']), JSON_UNESCAPED_UNICODE));

        // ── 6. Editor changes the text, then restores the previous version ────────────────
        $before = app(RevisionService::class)->snapshot($item);
        $goodRevision = app(RevisionService::class)->latestApplied($item);
        $this->assertNotNull($goodRevision);

        Livewire::test(EditCatalogItem::class, ['record' => $item->getRouteKey()])
            ->fillForm([
                'title' => ['ro' => 'Titlu schimbat din greșeală'],
                'description' => ['ro' => '<p>Text greșit.</p>'],
                'area_built_m2' => '12',
                'media_sets' => ['interior' => []],
            ])
            ->call('save')
            ->assertHasNoFormErrors();
        $item->refresh();
        $this->assertSame('Titlu schimbat din greșeală', $item->title['ro']);
        $this->assertEqualsWithDelta(12.0, (float) $item->area_built_m2, 0.001);
        $this->assertCount(0, $item->media()->wherePivot('collection', 'interior')->get());

        Livewire::test(RevisionsRelationManager::class, ['ownerRecord' => $item, 'pageClass' => EditCatalogItem::class])
            ->callTableAction('restore', $goodRevision);

        $item->refresh();
        $this->assertSame('Cabana Valea Bradului', $item->title['ro']);
        $this->assertSame('Valea Bradului Cabin', $item->title['en']);
        $this->assertEqualsWithDelta(96.5, (float) $item->area_built_m2, 0.001);
        $this->assertCount(3, $item->media()->wherePivot('collection', 'interior')->get(), 'restored photos');
        $this->assertSame([], app(RevisionService::class)->diff($before, app(RevisionService::class)->snapshot($item)), 'restore brings back exactly the previous content');
        // restore does not touch publication or prices, and history is never deleted
        $this->assertSame('published', $item->status);
        $this->assertSame('approved', $price->fresh()->approval_status);
        $this->assertSame('restore', $item->revisions()->reorder()->orderByDesc('id')->first()->kind);
        $this->assertTrue($item->revisions()->where('data->title->ro', 'Titlu schimbat din greșeală')->exists(), 'the wrong version stays in history');
        $this->assertSame(13, Media::count(), 'hero + 6 + 3 + plan + video + poster: nothing is deleted from the library');
    }
}
