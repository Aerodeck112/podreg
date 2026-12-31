<?php

namespace Tests\Feature\Chat;

use App\Domain\Chat\ChatSettings;
use App\Domain\Chat\FaqImporter;
use App\Domain\Chat\Knowledge\Search;
use App\Filament\Pages\Chat\AssistantSettings;
use App\Filament\Pages\Chat\AssistantSources;
use App\Filament\Resources\Chat\ApprovedAnswers\ApprovedAnswerResource;
use App\Filament\Resources\Chat\ApprovedAnswers\Pages\ListApprovedAnswers;
use App\Filament\Resources\Chat\Conversations\Pages\ListConversations;
use App\Filament\Resources\Chat\Conversations\Pages\ViewConversation;
use App\Filament\Resources\Chat\Unanswered\Pages\ListUnanswered;
use App\Models\AuditLog;
use App\Models\Chat\Conversation;
use App\Models\Chat\KnowledgeChunk;
use App\Models\Chat\Message;
use App\Models\Chat\Unanswered;
use App\Models\Faq;
use App\Models\Setting;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

/** Panoul „Asistent AI”: acces (ai.manage), surse, setări, răspunsuri aprobate, întrebări fără răspuns, conversații mascate, retenție. */
class ChatAdminTest extends ChatTestCase
{
    private const PM = '/cabane-case-lemn/poiana-marului/';

    protected function setUp(): void
    {
        parent::setUp();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    private function staff(string $role): User
    {
        return User::factory()->create(['role' => $role, 'is_active' => true]);
    }

    public function test_only_roles_with_ai_manage_reach_the_assistant_screens(): void
    {
        $this->ask('Mă numesc Ion Popescu, 0744 111 222. Este montajul inclus?', self::PM);
        $c = $this->conversation();
        $screens = [[AssistantSources::class, []], [AssistantSettings::class, []], [ListApprovedAnswers::class, []], [ListUnanswered::class, []], [ListConversations::class, []], [ViewConversation::class, ['record' => $c->id]]];

        foreach (['sales', 'editor', 'finance', 'translator'] as $role) {
            $this->actingAs($this->staff($role));
            foreach ($screens as [$class, $params]) {
                Livewire::test($class, $params)->assertForbidden();
            }
        }
        foreach (['admin', 'superadmin'] as $role) {
            $this->actingAs($this->staff($role));
            foreach ($screens as [$class, $params]) {
                Livewire::test($class, $params)->assertOk();
            }
        }
        $this->assertSame('Asistent AI', AssistantSources::getNavigationGroup());
        $this->assertSame('Asistent AI', ApprovedAnswerResource::getNavigationGroup());
    }

    public function test_sources_screen_shows_what_is_indexed_and_reindexes_on_demand(): void
    {
        $this->actingAs($this->staff('admin'));
        KnowledgeChunk::query()->delete();
        Livewire::test(AssistantSources::class)
            ->assertSee('Nicio sursă indexată')
            ->callAction('reindex')
            ->assertHasNoActionErrors()
            ->assertSee('Cabana Poiana Mărului')
            ->assertSee(self::PM)
            ->set('type', 'faq')
            ->assertDontSee(self::PM);
        $this->assertGreaterThan(0, KnowledgeChunk::where('locale', 'ro')->count());
        $this->assertNotNull(AuditLog::where('action', 'chat.index.rebuilt')->first());
    }

    public function test_settings_are_saved_and_exclusions_take_effect_immediately(): void
    {
        $this->actingAs($this->staff('admin'));
        $this->assertNotSame([], app(Search::class)->find('montaj inclus', 'ro', $this->item('poiana-marului')->id)['hits']);

        Livewire::test(AssistantSettings::class)
            ->assertDontSee('test-key-not-real')
            ->fillForm([
                'provider' => 'anthropic', 'tone' => 'Scurt și direct.', 'exclusion_paths' => ['/cabane-case-lemn/*'], 'exclusion_phrases' => [],
                'escalation_phrases' => ['garanție'], 'daily_cost_usd' => 2.5, 'monthly_cost_usd' => 40, 'conversation_cost_usd' => 0.3,
                'messages_per_conversation' => 20, 'rate_per_minute' => 8, 'retention_days' => 30, 'cite_raw_price' => false, 'offer_on_partial' => true, 'enabled' => true,
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('anthropic', ChatSettings::get('provider'));
        $this->assertSame(2_500_000, ChatSettings::limitMicro('daily_cost_usd'));
        $this->assertSame(30, (int) ChatSettings::get('retention_days'));
        $this->assertSame(['garanție'], ChatSettings::list('escalation.phrases'));
        // paginile excluse au ieșit din index în aceeași cerere
        $this->assertSame(0, KnowledgeChunk::where('url', 'like', '/cabane-case-lemn/%')->count());
        $this->assertNotNull(AuditLog::where('action', 'chat.settings.updated')->first());
        // nicio cheie API nu ajunge în baza de date
        $this->assertSame(0, Setting::where('key', 'like', '%key%')->count());

        // regula de escaladare definită din panou
        ChatSettings::set('provider', 'local');
        $res = $this->ask('Ce garanție are structura?');
        $this->assertSame('offered', $res->json('handoff.stage'));
        $this->assertStringContainsString('+40 752 675 675', $res->json('text'));
    }

    public function test_disabled_assistant_removes_the_widget_from_pages(): void
    {
        $this->withoutVite();
        $html = $this->get(self::PM)->assertOk()->getContent();
        $this->assertStringContainsString('data-chat-open', $html);
        $this->assertStringNotContainsString('<script src="/chat-assets', $html);     // nimic descărcat înainte de interacțiune
        $this->assertStringNotContainsString('<link rel="stylesheet" href="/chat-assets', $html);
        $this->assertStringContainsString('tel:', $html);

        ChatSettings::set('enabled', false);
        $this->assertStringNotContainsString('data-chat-open', $this->get(self::PM)->assertOk()->getContent());
    }

    public function test_faq_proposals_are_imported_unapproved_and_approval_controls_the_index(): void
    {
        $this->actingAs($this->staff('admin'));
        $before = Faq::count();
        Livewire::test(ListApprovedAnswers::class)->callAction('import')->assertHasNoActionErrors();
        $imported = Faq::count() - $before;
        $this->assertGreaterThan(10, $imported);
        $this->assertSame(0, Faq::where('id', '>', 0)->where('approved_for_ai', true)->where('is_active', false)->count());
        $this->assertSame(0, KnowledgeChunk::where('source_type', 'faq')->count()); // nimic neaprobat în index
        $this->assertSame(['created' => 0], array_intersect_key(app(FaqImporter::class)->import(), ['created' => 1])); // idempotent

        $faq = Faq::where('approved_for_ai', false)->whereNull('subject_type')->orderBy('id')->firstOrFail();
        Livewire::test(ListApprovedAnswers::class)->callTableAction('approve', $faq)->assertHasNoTableActionErrors();
        $this->assertTrue($faq->fresh()->approved_for_ai);
        $this->assertGreaterThan(0, KnowledgeChunk::where('source_type', 'faq')->where('source_id', $faq->id)->count());

        Livewire::test(ListApprovedAnswers::class)->callTableAction('withdraw', $faq)->assertHasNoTableActionErrors();
        $this->assertSame(0, KnowledgeChunk::where('source_type', 'faq')->where('source_id', $faq->id)->count());
        $this->assertNotNull(AuditLog::where('action', 'chat.answer.withdrawn')->first());
    }

    public function test_unanswered_questions_are_listed_without_contact_data_and_become_unapproved_drafts(): void
    {
        $this->ask('Aveți saună finlandeză? Scrieți-mi la ana@example.test sau 0744 111 222');
        $this->ask('Aveți saună finlandeză?');
        $row = Unanswered::firstOrFail();
        $this->assertStringNotContainsString('ana@example.test', $row->question);
        $this->assertStringNotContainsString('0744', $row->question);

        $this->actingAs($this->staff('admin'));
        Livewire::test(ListUnanswered::class)
            ->assertCanSeeTableRecords(Unanswered::all())
            ->callTableAction('answer', $row, ['question' => 'Aveți saune?', 'answer' => 'Momentan nu avem saune în ofertă.'])
            ->assertHasNoTableActionErrors();

        $faq = Faq::latest('id')->firstOrFail();
        $this->assertFalse($faq->approved_for_ai);
        $this->assertFalse($faq->is_active);
        $this->assertNotNull($row->fresh()->resolved_at);
        $this->token = null;
        $this->assertFalse($this->ask('Aveți saune?')->json('answered')); // neaprobat ⇒ nefolosit

        Livewire::test(ListApprovedAnswers::class)->callTableAction('approve', $faq);
        $this->token = null;
        $res = $this->ask('Aveți saune?');
        $this->assertTrue($res->json('answered'));
        $this->assertStringContainsString('Momentan nu avem saune', $res->json('text'));
    }

    public function test_conversation_transcript_is_masked_by_default_and_reveal_is_audited(): void
    {
        $this->ask('Mă numesc Ion Popescu, telefon 0744 111 222, e-mail ion@example.test. Este montajul inclus?', self::PM);
        $c = $this->conversation();
        $this->actingAs($admin = $this->staff('admin'));

        Livewire::test(ListConversations::class)->assertCanSeeTableRecords([$c])->assertDontSee('0744')->assertDontSee('Ion Popescu');

        $page = Livewire::test(ViewConversation::class, ['record' => $c->id])
            ->assertSee('[telefon]')->assertSee('[e-mail]')->assertSee('[nume]')
            ->assertDontSee('0744 111 222')->assertDontSee('ion@example.test')->assertDontSee('Ion Popescu')
            ->assertSee('Este montajul inclus?');
        $this->assertSame(0, AuditLog::where('action', 'privacy.chat.conversation_revealed')->count());

        $page->callAction('reveal')->assertSee('0744 111 222')->assertSee('ion@example.test');
        $log = AuditLog::where('action', 'privacy.chat.conversation_revealed')->firstOrFail();
        $this->assertSame($admin->id, $log->user_id);
        $this->assertSame($c->id, (int) $log->subject_id);
    }

    public function test_purge_job_deletes_conversations_older_than_the_configured_retention(): void
    {
        $this->ask('Este montajul inclus?', self::PM);
        $old = $this->conversation();
        $old->forceFill(['last_activity_at' => now()->subDays(40)])->save();
        $this->token = null;
        $this->ask('Cât costă?', self::PM);
        $fresh = $this->conversation();

        Artisan::call('chat:purge');
        $this->assertNotNull(Conversation::find($old->id)); // 90 de zile implicit

        ChatSettings::set('retention_days', 30);
        Artisan::call('chat:purge');
        $this->assertNull(Conversation::find($old->id));
        $this->assertSame(0, Message::where('conversation_id', $old->id)->count());
        $this->assertNotNull(Conversation::find($fresh->id));
    }

    public function test_bulk_edits_that_bypass_model_events_are_caught_by_the_scheduled_reindex_and_at_read_time(): void
    {
        $item = $this->item('poiana-marului');
        DB::table('catalog_items')->where('id', $item->id)->update(['published_locales' => json_encode([])]);
        // la citire: bucățile sursei nepublicate nu se mai folosesc, chiar înainte de reindexare
        $this->assertFalse($this->ask('Este montajul inclus la Poiana Mărului?')->json('answered'));
        Artisan::call('chat:reindex');
        $this->assertSame(0, KnowledgeChunk::where('source_type', 'item')->where('source_id', $item->id)->count());
    }
}
