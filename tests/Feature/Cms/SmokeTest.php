<?php

namespace Tests\Feature\Cms;

use App\Filament\Pages\Cms\CompanySettings;
use App\Filament\Resources\Cms\Banners\BannerResource;
use App\Filament\Resources\Cms\CatalogItems\CatalogItemResource;
use App\Filament\Resources\Cms\Categories\CategoryResource;
use App\Filament\Resources\Cms\Faqs\FaqResource;
use App\Filament\Resources\Cms\Media\MediaResource;
use App\Filament\Resources\Cms\Menus\MenuItemResource;
use App\Filament\Resources\Cms\Pages\PageResource;
use App\Filament\Resources\Cms\Redirects\RedirectResource;
use App\Filament\Resources\Cms\Reviews\ReviewResource;
use App\Filament\Resources\Cms\Revisions\RevisionResource;
use App\Models\Page;

/** Every CMS screen renders (Romanian UI) for an editor. */
class SmokeTest extends CmsTestCase
{
    public function test_model_pages_render_for_editor(): void
    {
        $item = $this->item();
        $this->actingAs($this->editor);
        $this->get(CatalogItemResource::getUrl('index'))->assertOk()->assertSee('Adaugă model');
        $this->get(CatalogItemResource::getUrl('create'))->assertOk()->assertSee('Tip și categorie');
        $this->get(CatalogItemResource::getUrl('edit', ['record' => $item]))->assertOk()->assertSee('Ce mai lipsește pentru publicare');
        $this->get(CatalogItemResource::getUrl('preview', ['record' => $item]))->assertOk()->assertSee('Telefon');
    }

    public function test_all_other_cms_screens_render(): void
    {
        $page = Page::create(['code' => 'despre', 'slug' => ['ro' => 'despre'], 'title' => ['ro' => 'Despre noi']]);
        $this->actingAs($this->editor);
        foreach ([PageResource::class, CategoryResource::class, MenuItemResource::class, MediaResource::class, FaqResource::class,
            ReviewResource::class, RedirectResource::class, BannerResource::class, RevisionResource::class] as $resource) {
            $this->get($resource::getUrl('index'))->assertOk();
        }
        $this->get(PageResource::getUrl('create'))->assertOk();
        $this->get(PageResource::getUrl('edit', ['record' => $page]))->assertOk()->assertSee('Despre noi');
        $this->get(PageResource::getUrl('preview', ['record' => $page]))->assertOk();
        $this->get(CategoryResource::getUrl('create'))->assertOk();
        $this->get(CategoryResource::getUrl('edit', ['record' => $this->category()]))->assertOk();
        $this->get(CompanySettings::getUrl())->assertOk()->assertSee('Date de identificare');
    }
}
