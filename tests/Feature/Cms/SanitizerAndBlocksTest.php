<?php

namespace Tests\Feature\Cms;

use App\Domain\Cms\BlockRegistry;
use App\Domain\Cms\HtmlSanitizer;
use App\Domain\Cms\MediaLibrary;
use App\Filament\Resources\Cms\Pages\Pages\CreatePage;
use App\Filament\Resources\Cms\Pages\Pages\EditPage;
use App\Models\Page;
use Livewire\Livewire;

class SanitizerAndBlocksTest extends CmsTestCase
{
    public function test_html_sanitizer_removes_xss_vectors_and_keeps_formatting(): void
    {
        $dirty = <<<'HTML'
            <h2 onclick="steal()">Titlu</h2>
            <p style="color:red" class="x">Text <strong>îngroșat</strong> și <em>cursiv</em> cu diacritice: ăîâșț.</p>
            <script>alert('xss')</script>
            <img src="x" onerror="alert(1)" alt="poză">
            <a href="javascript:alert(1)">rău</a>
            <a href="  JaVaScRiPt:alert(1)">rău2</a>
            <a href="data:text/html;base64,PHNjcmlwdD4=">rău3</a>
            <a href="/contact/" target="_blank">bun</a>
            <a href="https://podreg.ro/x" onmouseover="x()">extern</a>
            <iframe src="https://evil.example/"></iframe>
            <svg><script>alert(2)</script></svg>
            <style>body{display:none}</style>
            <form action="https://evil.example"><input name="p"></form>
            <object data="x.swf"></object><embed src="x.swf">
            <div><ul><li>unu</li><li>doi</li></ul></div>
            <!-- comentariu -->
            <math><mi xlink:href="javascript:alert(3)">x</mi></math>
            HTML;
        $clean = HtmlSanitizer::clean($dirty);

        foreach (['<script', 'alert(', 'onerror', 'onclick', 'onmouseover', 'javascript:', 'data:text', '<iframe', '<svg', '<style', '<form', '<input',
            '<object', '<embed', 'style=', 'evil.example', '<!--', '<math', 'steal'] as $bad) {
            $this->assertStringNotContainsStringIgnoringCase($bad, $clean, "must not contain {$bad}");
        }
        $this->assertStringContainsString('<h2>Titlu</h2>', $clean);
        $this->assertStringContainsString('<strong>îngroșat</strong>', $clean);
        $this->assertStringContainsString('<p class="x">Text', $clean, 'harmless classes stay, inline style goes');
        $this->assertStringContainsString('ăîâșț', $clean);
        $this->assertStringContainsString('<li>unu</li>', $clean);
        $this->assertStringContainsString('<a href="/contact/" target="_blank" rel="noopener noreferrer">bun</a>', $clean);
        $this->assertStringContainsString('<a href="https://podreg.ro/x">extern</a>', $clean);
        $this->assertStringContainsString('<img src="x" alt="poză">', $clean);
        $this->assertSame('', HtmlSanitizer::clean(''));
        $this->assertNull(HtmlSanitizer::clean(null));
        $this->assertNull(HtmlSanitizer::safeUrl('//evil.example/x'));
        $this->assertNull(HtmlSanitizer::safeUrl("java\tscript:alert(1)"));
    }

    public function test_content_saved_through_the_page_form_is_sanitized(): void
    {
        $this->actingAs($this->editor);
        Livewire::test(CreatePage::class)
            ->fillForm([
                'template' => 'free',
                'title' => ['ro' => 'Despre <b>noi</b><script>alert(1)</script>'],
                'summary' => ['ro' => 'Rezumat <img src=x onerror=alert(1)>'],
            ])
            ->set('data.blocks.ro', [
                ['type' => 'rich_text', 'data' => ['html' => '<p>Salut</p><script>alert(1)</script><iframe src="https://evil.example"></iframe>', 'enabled' => true]],
                ['type' => 'cta', 'data' => ['title' => 'Cere <i>ofertă</i>', 'button_label' => 'Scrie-ne', 'button_url' => '/contact/', 'style' => 'primary', 'enabled' => true]],
                ['type' => 'embed', 'data' => ['provider' => 'youtube', 'url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ', 'enabled' => true]],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $page = Page::firstOrFail();
        $this->assertSame('Despre noi', $page->title['ro']);
        $this->assertSame('despre-noi', $page->slug['ro']);
        $this->assertSame('despre-noi', $page->code);
        $this->assertStringNotContainsString('<', $page->summary['ro']);
        $blocks = $page->blocks['ro'];
        $this->assertSame('<p>Salut</p>', $blocks[0]['data']['html']);
        $this->assertSame('Cere ofertă', $blocks[1]['data']['title']);
        $this->assertSame(['type' => 'embed', 'enabled' => true, 'data' => ['provider' => 'youtube', 'url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ']], $blocks[2]);
        $this->assertStringNotContainsString('script', json_encode($page->getAttributes()));
    }

    public function test_embed_accepts_only_allowed_providers_and_javascript_urls_are_rejected(): void
    {
        $this->assertSame('https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ', BlockRegistry::embedSrc('youtube', 'https://youtu.be/dQw4w9WgXcQ'));
        $this->assertSame('https://player.vimeo.com/video/123456789', BlockRegistry::embedSrc('vimeo', 'https://vimeo.com/123456789'));
        $this->assertNotNull(BlockRegistry::embedSrc('facebook', 'https://www.facebook.com/podreg/videos/1234567890/'));
        $this->assertNull(BlockRegistry::embedSrc('youtube', 'https://evil.example/watch?v=dQw4w9WgXcQ'));
        $this->assertNull(BlockRegistry::embedSrc('youtube', 'https://youtube.com.evil.example/embed/dQw4w9WgXcQ'));
        $this->assertNull(BlockRegistry::embedSrc('youtube', 'javascript:alert(1)'));
        $this->assertNull(BlockRegistry::embedSrc('tiktok', 'https://www.tiktok.com/@x/video/1'));

        $this->actingAs($this->editor);
        Livewire::test(CreatePage::class)
            ->fillForm(['template' => 'free', 'title' => ['ro' => 'Video']])
            ->set('data.blocks.ro', [['type' => 'embed', 'data' => ['provider' => 'youtube', 'url' => 'https://evil.example/embed/abcdefgh', 'enabled' => true]]])
            ->call('create')
            ->assertHasErrors(['data.blocks.ro']);
        $this->assertSame(0, Page::count());

        $errors = BlockRegistry::validate(BlockRegistry::normalize([
            ['type' => 'cta', 'data' => ['title' => 'x', 'button_label' => 'y', 'button_url' => 'javascript:alert(1)', 'style' => 'primary']],
            ['type' => 'necunoscut', 'data' => []],
        ]));
        $this->assertArrayHasKey('0.button_url', $errors);
    }

    public function test_disabling_a_block_keeps_its_data_and_reordering_is_preserved(): void
    {
        $media = app(MediaLibrary::class)->store($this->image('g.jpg', 500, 400));
        $page = Page::create(['code' => 'servicii', 'slug' => ['ro' => 'servicii'], 'title' => ['ro' => 'Servicii'], 'blocks' => ['ro' => [
            ['type' => 'rich_text', 'enabled' => true, 'data' => ['html' => '<p>Primul</p>']],
            ['type' => 'gallery', 'enabled' => true, 'data' => ['media_ids' => [$media->id], 'layout' => 'carousel']],
            ['type' => 'specs_table', 'enabled' => true, 'data' => ['rows' => [['Suprafață', '114 m²'], ['Niveluri', '2']]]],
            ['type' => 'faq', 'enabled' => true, 'data' => ['items' => [['q' => 'Cât durează?', 'a' => '<p>Depinde de proiect.</p>']]]],
            ['type' => 'table', 'enabled' => true, 'data' => ['head' => ['Model', 'Suprafață'], 'rows' => [['A', '20 m²'], ['B', '']]]],
        ]]]);
        $original = $page->blocks['ro'];

        $this->actingAs($this->editor);
        $component = Livewire::test(EditPage::class, ['record' => $page->getRouteKey()]);
        $state = array_values($component->get('data.blocks.ro'));
        $this->assertCount(5, $state);
        $this->assertSame('Suprafață', $state[2]['data']['rows'][array_key_first($state[2]['data']['rows'])]['label']);
        $this->assertSame('Model | Suprafață', $state[4]['data']['head_line']);

        // disable the gallery and the FAQ, move the specs table to the top
        $state[1]['data']['enabled'] = false;
        $state[3]['data']['enabled'] = false;
        $reordered = [$state[2], $state[0], $state[1], $state[3], $state[4]];
        $component->set('data.blocks.ro', $reordered)->call('save')->assertHasNoFormErrors();

        $saved = $page->fresh()->blocks['ro'];
        $this->assertSame(['specs_table', 'rich_text', 'gallery', 'faq', 'table'], array_column($saved, 'type'));
        $this->assertSame([true, true, false, false, true], array_column($saved, 'enabled'));
        $this->assertSame($original[1]['data'], $saved[2]['data'], 'a disabled gallery keeps its photos and layout');
        $this->assertSame($original[3]['data'], $saved[3]['data'], 'a disabled FAQ keeps its questions');
        $this->assertSame($original[2]['data'], $saved[0]['data']);
        $this->assertSame($original[4]['data'], $saved[4]['data']);

        // re-enabling brings it back unchanged
        $component = Livewire::test(EditPage::class, ['record' => $page->getRouteKey()]);
        $state = array_values($component->get('data.blocks.ro'));
        $state[2]['data']['enabled'] = true;
        $component->set('data.blocks.ro', $state)->call('save')->assertHasNoFormErrors();
        $this->assertSame(['type' => 'gallery', 'enabled' => true, 'data' => $original[1]['data']], $page->fresh()->blocks['ro'][2]);
        $this->assertSame([['type' => 'Pagină', 'id' => $page->id, 'label' => 'Servicii', 'where' => 'Bloc de conținut (RO)']], app(MediaLibrary::class)->usages($media));
    }

    public function test_an_incomplete_block_blocks_saving_only_while_enabled(): void
    {
        $this->assertNotEmpty(BlockRegistry::validate([['type' => 'cta', 'enabled' => true, 'data' => ['title' => '', 'button_label' => '', 'button_url' => null, 'style' => 'primary']]]));
        $this->assertSame([], BlockRegistry::validate([['type' => 'cta', 'enabled' => false, 'data' => ['title' => '', 'button_label' => '', 'button_url' => null, 'style' => 'primary']]]));
        $this->assertSame(['rich_text', 'gallery', 'specs_table', 'table', 'faq', 'cta', 'video', 'embed', 'reviews', 'banner', 'price_note', 'form'], BlockRegistry::types());
    }
}
