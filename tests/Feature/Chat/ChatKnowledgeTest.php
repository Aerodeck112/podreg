<?php

namespace Tests\Feature\Chat;

use App\Domain\Chat\ChatSettings;
use App\Domain\Chat\FaqImporter;
use App\Domain\Chat\Knowledge\Indexer;
use App\Domain\Chat\Knowledge\Search;
use App\Domain\Chat\Knowledge\Tokenizer;
use App\Models\Chat\KnowledgeChunk;
use App\Models\Chat\KnowledgeTerm;
use App\Models\Faq;
use App\Models\Page;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

/** Indexul local: doar conținut publicat, pe limbi; actualizare la editare; retragere imediată la dezactivare. */
class ChatKnowledgeTest extends ChatTestCase
{
    public function test_tokenizer_strips_diacritics_stems_and_keeps_cyrillic(): void
    {
        $this->assertSame(Tokenizer::tokens('montajul', 'ro'), Tokenizer::tokens('Montaj', 'ro'));
        $this->assertSame(Tokenizer::tokens('Răstolița', 'ro'), Tokenizer::tokens('rastolita', 'ro'));
        $this->assertSame(['inclus'], array_values(array_unique(array_merge(Tokenizer::tokens('inclus', 'ro'), Tokenizer::tokens('incluse', 'ro'), Tokenizer::tokens('inclusă', 'ro')))));
        $this->assertSame(Tokenizer::tokens('deliveries', 'en'), Tokenizer::tokens('delivery', 'en'));
        $this->assertSame(Tokenizer::tokens('livraisons', 'fr'), Tokenizer::tokens('livraison', 'fr'));
        $this->assertSame(Tokenizer::tokens('къщата', 'bg'), Tokenizer::tokens('къща', 'bg'));
        $this->assertSame([], Tokenizer::tokens('și de la în', 'ro'));
        $this->assertContains('22', Tokenizer::tokens('casa de 22 m²', 'ro'));
    }

    public function test_only_published_content_is_indexed_and_each_chunk_keeps_title_and_source_url(): void
    {
        $chunks = KnowledgeChunk::all();
        $this->assertGreaterThan(0, $chunks->count());
        $pm = $chunks->where('source_type', 'item')->where('source_id', $this->item('poiana-marului')->id);
        $this->assertGreaterThanOrEqual(2, $pm->count());
        foreach ($pm as $c) {
            $this->assertSame('Cabana Poiana Mărului', $c->title);
            $this->assertSame('/cabane-case-lemn/poiana-marului/', $c->url);
            $this->assertSame('ro', $c->locale);
        }
        // nimic nepublicat, nicio altă limbă decât cele publicate, nicio întrebare neaprobată
        $this->assertSame(['ro'], $chunks->pluck('locale')->unique()->values()->all());
        app(FaqImporter::class)->import();
        $this->assertGreaterThan(20, Faq::count());
        $this->assertSame(0, Faq::where('approved_for_ai', true)->count());
        $this->assertSame(0, KnowledgeChunk::where('source_type', 'faq')->count());
        // prețurile nu intră în index: se citesc live, din serviciul de preț
        $this->assertSame(0, KnowledgeChunk::where('body', 'like', '%56.960%')->count());
        $this->assertSame(0, KnowledgeChunk::where('body', 'like', '%44,875%')->count());
        $this->assertSame(0, KnowledgeChunk::where('body', 'like', '%375%')->count());
    }

    public function test_draft_items_and_draft_pages_are_not_indexed(): void
    {
        $item = $this->item('tiny-house-23');
        $item->update(['status' => 'draft']);
        $this->assertSame(0, KnowledgeChunk::where('source_type', 'item')->where('source_id', $item->id)->count());

        $page = Page::create(['code' => 'ghid-teren', 'slug' => ['ro' => 'ghid-teren'], 'title' => ['ro' => 'Ghid de teren'], 'summary' => ['ro' => 'Accesul camionului și suportul casei.'], 'status' => 'draft', 'published_locales' => ['ro']]);
        $this->assertSame(0, KnowledgeChunk::where('source_type', 'page')->where('source_id', $page->id)->count());
        $page->update(['status' => 'published']);
        $this->assertSame(1, KnowledgeChunk::where('source_type', 'page')->where('source_id', $page->id)->count());
        $this->assertSame('/ghid-teren/', KnowledgeChunk::where('source_type', 'page')->where('source_id', $page->id)->value('url'));
    }

    public function test_edit_is_reindexed_by_the_short_scheduled_job(): void
    {
        $item = $this->item('poiana-marului');
        $search = app(Search::class);
        $this->assertSame([], $search->find('șemineu', 'ro')['hits']);

        $item->update(['summary' => ['ro' => 'Cabană din lemn masiv cu șemineu în living.']]);
        $this->assertSame(1, DB::table('knowledge_dirty')->where('source_type', 'item')->where('source_id', $item->id)->count());
        Artisan::call('chat:reindex-dirty');

        $hits = $search->find('șemineu', 'ro')['hits'];
        $this->assertNotEmpty($hits);
        $this->assertSame($item->id, (int) $hits[0]['chunk']->source_id);
        $this->assertSame(0, DB::table('knowledge_dirty')->count());
        // textul vechi nu mai există
        $this->assertSame(0, KnowledgeChunk::where('body', 'like', '%terasă opțională de 30 m²%')->where('kind', 'overview')->count());
    }

    public function test_unpublish_removes_chunks_in_the_same_request(): void
    {
        $item = $this->item('poiana-marului');
        $this->assertGreaterThan(0, KnowledgeChunk::where('source_id', $item->id)->where('source_type', 'item')->count());

        $item->update(['published_locales' => []]); // fără job, fără cron
        $this->assertSame(0, KnowledgeChunk::where('source_id', $item->id)->where('source_type', 'item')->count());
        $this->assertSame(0, KnowledgeTerm::whereNotIn('chunk_id', KnowledgeChunk::pluck('id'))->count());

        $item->update(['published_locales' => ['ro']]);
        $this->assertGreaterThan(0, KnowledgeChunk::where('source_id', $item->id)->where('source_type', 'item')->count());
        $item->delete();
        $this->assertSame(0, KnowledgeChunk::where('source_id', $item->id)->where('source_type', 'item')->count());
    }

    public function test_faq_enters_on_approval_and_leaves_immediately_when_approval_is_withdrawn(): void
    {
        $faq = $this->approveFaq('Ce înseamnă «EXW Răstolița»?');
        $this->assertSame(1, KnowledgeChunk::where('source_type', 'faq')->where('source_id', $faq->id)->count());
        $this->assertStringContainsString('Răstolița', $this->ask('Ce înseamnă EXW?')->json('text'));

        $faq->update(['approved_for_ai' => false]);
        $this->assertSame(0, KnowledgeChunk::where('source_type', 'faq')->count());
        $this->token = null;
        $this->assertFalse($this->ask('Ce înseamnă EXW?')->json('answered'));
    }

    public function test_change_made_without_model_events_is_caught_at_read_time(): void
    {
        $item = $this->item('poiana-marului');
        // actualizare în masă: fără observere
        DB::table('catalog_items')->where('id', $item->id)->update(['status' => 'draft']);
        $this->assertGreaterThan(0, KnowledgeChunk::where('source_id', $item->id)->where('source_type', 'item')->count());

        $res = $this->ask('Este montajul inclus la Poiana Mărului?');
        $this->assertStringNotContainsString('poiana-marului', json_encode($res->json('sources')));
        $this->assertSame(0, KnowledgeChunk::where('source_id', $item->id)->where('source_type', 'item')->count());
    }

    public function test_excluded_paths_and_phrases_are_not_indexed(): void
    {
        ChatSettings::set('exclusions.paths', ['/tiny-house-23/']);
        ChatSettings::set('exclusions.phrases', ['lemn profilat']);
        $counts = app(Indexer::class)->rebuild();
        $this->assertGreaterThan(0, $counts['item']);
        $this->assertSame(0, KnowledgeChunk::where('source_id', $this->item('tiny-house-23')->id)->where('source_type', 'item')->count());
        $this->assertSame(0, KnowledgeChunk::where('title', 'like', '%lemn profilat%')->count());
        $this->assertGreaterThan(0, KnowledgeChunk::where('source_id', $this->item('poiana-marului')->id)->count());
    }

    public function test_full_rebuild_is_idempotent(): void
    {
        $before = KnowledgeChunk::count();
        app(Indexer::class)->rebuild();
        $this->assertSame($before, KnowledgeChunk::count());
        $this->assertSame(0, KnowledgeTerm::whereNotIn('chunk_id', KnowledgeChunk::pluck('id'))->count());
    }
}
