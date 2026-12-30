<?php

namespace Tests\Feature\Cms;

use App\Domain\Cms\MediaLibrary;
use App\Domain\Cms\RevisionService;
use App\Filament\Resources\Cms\CatalogItems\Pages\EditCatalogItem;
use App\Filament\Resources\Cms\Pages\Pages\EditPage;
use App\Filament\Resources\Cms\Revisions\Pages\ManageRevisions;
use App\Filament\Support\RevisionsRelationManager;
use App\Models\Page;
use App\Models\Revision;
use Livewire\Livewire;

class RevisionTest extends CmsTestCase
{
    private function service(): RevisionService
    {
        return app(RevisionService::class);
    }

    public function test_every_save_creates_a_revision_and_the_first_change_keeps_the_previous_state(): void
    {
        $item = $this->item(['title' => ['ro' => 'Inițial']]);
        $this->actingAs($this->editor);

        Livewire::test(EditCatalogItem::class, ['record' => $item->getRouteKey()])
            ->fillForm(['title' => ['ro' => 'A doua versiune']])->call('save')->assertHasNoFormErrors()
            ->fillForm(['title' => ['ro' => 'A treia versiune']])->call('save')->assertHasNoFormErrors()
            ->call('save'); // saving again without changes adds nothing

        $revisions = $item->revisions()->reorder()->orderBy('id')->get();
        $this->assertSame(['Inițial', 'A doua versiune', 'A treia versiune'], $revisions->map(fn ($r) => $r->data['title']['ro'])->all());
        $this->assertSame(['manual', 'manual', 'manual'], $revisions->pluck('kind')->all());
        $this->assertSame($this->editor->id, $revisions->last()->user_id);
    }

    public function test_restore_returns_exactly_the_old_content_and_adds_a_restore_revision(): void
    {
        $library = app(MediaLibrary::class);
        $a = $library->store($this->image('a.jpg', 300, 200));
        $b = $library->store($this->image('b.jpg', 300, 200));
        $item = $this->item([
            'title' => ['ro' => 'Cabana A', 'en' => 'Cabin A'], 'description' => ['ro' => '<p>Text <strong>vechi</strong>.</p>'],
            'area_built_m2' => '114.00', 'levels' => 2, 'spec_sources' => ['area_built_m2' => ['source' => 'plan']],
            'blocks' => ['ro' => [['type' => 'price_note', 'enabled' => false, 'data' => ['text' => 'Notă']]]],
            'sku' => 'SKU-1', 'status' => 'published', 'published_locales' => ['ro'],
        ]);
        $library->attach($item, $a, 'exterior');
        $library->attach($item, $b, 'exterior');
        $old = $this->service()->record($item, 'manual', 'v1', $this->editor->id);
        $snapshot = $this->service()->snapshot($item);

        $item->update(['title' => ['ro' => 'Stricat'], 'description' => ['ro' => '<p>Alt text</p>'], 'area_built_m2' => null, 'levels' => 5,
            'blocks' => ['ro' => []], 'spec_sources' => null, 'sku' => 'SKU-2', 'status' => 'draft']);
        $library->syncCollection($item, 'exterior', [$b->id]);
        $library->attach($item, $b, 'hero');
        $this->service()->record($item->fresh(), 'manual', 'v2', $this->editor->id);
        $count = Revision::count();

        $this->actingAs($this->editor);
        $this->service()->restore($old);

        $item->refresh();
        $this->assertSame($snapshot, $this->service()->snapshot($item), 'content identical to the restored version');
        $this->assertSame(['ro' => 'Cabana A', 'en' => 'Cabin A'], $item->title);
        $this->assertSame([$a->id, $b->id], $library->collections($item)['exterior']);
        $this->assertArrayNotHasKey('hero', $library->collections($item));
        // not part of content: untouched by restore
        $this->assertSame('SKU-2', $item->sku);
        $this->assertSame('draft', $item->status);
        // history only grows
        $this->assertSame($count + 1, Revision::count());
        $last = $item->revisions()->reorder()->orderByDesc('id')->first();
        $this->assertSame('restore', $last->kind);
        $this->assertStringContainsString('#'.$old->id, $last->note);
        $this->assertTrue($item->revisions()->where('note', 'v2')->exists());
    }

    public function test_translator_cannot_restore(): void
    {
        $item = $this->item();
        $rev = $this->service()->record($item, 'manual', null, $this->editor->id);
        $this->actingAs($this->translator);
        Livewire::test(RevisionsRelationManager::class, ['ownerRecord' => $item, 'pageClass' => EditCatalogItem::class])
            ->assertTableActionHidden('restore', $rev)
            ->assertTableActionVisible('compare', $rev);
    }

    public function test_autosave_stores_unsaved_form_state_and_keeps_only_the_latest_ones(): void
    {
        $page = Page::create(['code' => 'p', 'slug' => ['ro' => 'p'], 'title' => ['ro' => 'Salvat']]);
        $this->actingAs($this->editor);

        $component = Livewire::test(EditPage::class, ['record' => $page->getRouteKey()]);
        $component->call('autosave');
        $this->assertSame(0, $page->revisions()->where('kind', 'autosave')->count(), 'nothing unsaved, nothing stored');

        $component->set('data.title.ro', 'Nesalvat încă')->call('autosave')->call('autosave');
        $autosaves = $page->revisions()->where('kind', 'autosave')->get();
        $this->assertCount(1, $autosaves, 'identical autosaves are not duplicated');
        $this->assertSame('Nesalvat încă', $autosaves->first()->data['title']['ro']);
        $this->assertSame('Salvat', $page->fresh()->title['ro'], 'autosave never changes the live content');

        for ($i = 1; $i <= RevisionService::AUTOSAVE_KEEP + 5; $i++) {
            $this->service()->autosave($page, ['title' => ['ro' => "Ciorna {$i}"]], $this->editor->id);
        }
        $this->assertSame(RevisionService::AUTOSAVE_KEEP, $page->revisions()->where('kind', 'autosave')->count());
        $newest = $page->revisions()->where('kind', 'autosave')->reorder()->orderByDesc('id')->first();
        $this->assertSame('Ciorna '.(RevisionService::AUTOSAVE_KEEP + 5), $newest->data['title']['ro']);

        // an autosave can be brought back; other fields are kept
        $page->update(['summary' => ['ro' => 'Rezumat']]);
        $this->service()->restore($newest);
        $this->assertSame($newest->data['title']['ro'], $page->fresh()->title['ro']);
        $this->assertSame('Rezumat', $page->fresh()->summary['ro']);
    }

    public function test_editorial_proposals_are_applied_only_when_approved_and_the_imported_original_stays_recoverable(): void
    {
        // what the importer does: content as found + `original` revision + a proposed rewrite
        $page = Page::create(['code' => 'despre', 'slug' => ['ro' => 'despre-noi'], 'title' => ['ro' => 'Despre noi (text vechi)'],
            'summary' => ['ro' => 'Rezumat vechi'], 'source_key' => 'wp:/despre-noi/']);
        $original = $page->revisions()->create(['kind' => 'original', 'status' => 'applied', 'data' => $this->service()->snapshot($page), 'note' => 'Import WordPress']);
        $p1 = $this->service()->propose($page, ['title' => ['ro' => 'Despre atelierul PODREG'], 'status' => 'published', 'code' => 'hack'], 'Reformulare propusă');
        $p2 = $this->service()->propose($page, ['summary' => ['ro' => 'Rezumat propus, de respins']], 'A doua propunere');

        $this->assertSame('pending_review', $p1->status);
        $this->assertSame(['title'], array_keys($p1->data), 'a proposal can carry content fields only');
        $this->assertSame('Despre noi (text vechi)', $page->fresh()->title['ro'], 'a proposal changes nothing until approved');

        $this->actingAs($this->translator);
        Livewire::test(ManageRevisions::class)->assertCanSeeTableRecords([$p1, $p2])
            ->assertTableActionHidden('approve', $p1)->assertTableActionHidden('reject', $p1);

        $this->actingAs($this->editor);
        Livewire::test(ManageRevisions::class)
            ->assertCanSeeTableRecords([$p1, $p2])
            ->assertCanNotSeeTableRecords([$original])
            ->callTableAction('approve', $p1)
            ->callTableAction('reject', $p2, data: ['reason' => 'Nu este exact']);

        $page->refresh();
        $this->assertSame('Despre atelierul PODREG', $page->title['ro']);
        $this->assertSame('Rezumat vechi', $page->summary['ro'], 'the rejected proposal was not applied');
        $this->assertSame('draft', $page->status);
        $this->assertSame('applied', $p1->fresh()->status);
        $this->assertSame($this->editor->id, $p1->fresh()->reviewed_by);
        $this->assertNotNull($p1->fresh()->reviewed_at);
        $this->assertSame('rejected', $p2->fresh()->status);
        $this->assertStringContainsString('Nu este exact', $p2->fresh()->note);

        // a rejected proposal cannot be restored; the original always can
        try {
            $this->service()->restore($p2->fresh());
            $this->fail('rejected proposal must not be restorable');
        } catch (\DomainException) {
            $this->addToAssertionCount(1);
        }
        $this->assertSame($original->id, $this->service()->original($page)->id);
        $this->service()->restore($original);
        $this->assertSame('Despre noi (text vechi)', $page->fresh()->title['ro']);
        $this->assertSame(1, $page->revisions()->where('kind', 'original')->count());
        $this->assertSame($original->data, $original->fresh()->data, 'the original revision is never modified');
    }

    public function test_diff_lists_only_changed_fields_with_marked_text(): void
    {
        $diff = $this->service()->diff(
            ['title' => ['ro' => 'Cabana din lemn masiv', 'en' => 'Cabin'], 'area_built_m2' => '114.00', 'levels' => 2, 'summary' => null],
            ['title' => ['ro' => 'Cabana din lemn rotund', 'en' => 'Cabin'], 'area_built_m2' => 114, 'levels' => 3, 'summary' => ['ro' => '<b>Nou</b>']],
        );
        $byKey = collect($diff)->keyBy('key');
        $this->assertSame(['levels', 'summary.ro', 'title.ro'], $byKey->keys()->sort()->values()->all(), '114.00 and 114 are the same; EN unchanged');
        $this->assertSame('Titlu › RO', $byKey['title.ro']['label']);
        $this->assertSame('Cabana din lemn <del>masiv</del> <ins>rotund</ins>', $byKey['title.ro']['html']);
        $this->assertSame('<ins>Nou</ins>', $byKey['summary.ro']['html']);

        $item = $this->item(['title' => ['ro' => 'Unu']]);
        $rev = $this->service()->record($item, 'manual', null, $this->editor->id);
        $item->update(['title' => ['ro' => 'Doi']]);
        $this->actingAs($this->editor);
        Livewire::test(RevisionsRelationManager::class, ['ownerRecord' => $item, 'pageClass' => EditCatalogItem::class])
            ->assertTableActionVisible('compare', $rev);
        $html = view('filament.cms.revision-diff', ['revision' => $rev, 'changes' => $this->service()->diffWithCurrent($rev)])->render();
        $this->assertStringContainsString('Titlu › RO', $html);
        $this->assertStringContainsString('<del>Doi</del> <ins>Unu</ins>', $html);
    }
}
