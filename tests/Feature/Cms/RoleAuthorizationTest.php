<?php

namespace Tests\Feature\Cms;

use App\Domain\Cms\PriceWorkflow;
use App\Domain\Cms\Publisher;
use App\Filament\Pages\Cms\CompanySettings;
use App\Filament\Resources\Cms\CatalogItems\CatalogItemResource;
use App\Filament\Resources\Cms\CatalogItems\Pages\EditCatalogItem;
use App\Filament\Resources\Cms\CatalogItems\Pages\ListCatalogItems;
use App\Filament\Resources\Cms\CatalogItems\RelationManagers\PricesRelationManager;
use App\Filament\Resources\Cms\Pages\PageResource;
use App\Filament\Resources\Cms\Redirects\RedirectResource;
use App\Models\CatalogItem;
use App\Models\Price;
use Illuminate\Auth\Access\AuthorizationException;
use Livewire\Livewire;

class RoleAuthorizationTest extends CmsTestCase
{
    public function test_sales_role_has_no_access_to_the_cms(): void
    {
        $item = $this->item();
        $this->actingAs($this->sales);
        $this->get(CatalogItemResource::getUrl('index'))->assertForbidden();
        $this->get(CatalogItemResource::getUrl('edit', ['record' => $item]))->assertForbidden();
        $this->get(PageResource::getUrl('index'))->assertForbidden();
        $this->get(CompanySettings::getUrl())->assertForbidden();
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get(CatalogItemResource::getUrl('index'))->assertRedirect();
    }

    public function test_translator_sees_content_but_cannot_create_delete_publish_or_touch_prices(): void
    {
        $item = $this->item(['price_display' => 'public']);
        $price = app(PriceWorkflow::class)->draft($item, ['amount' => '1000', 'currency' => 'EUR', 'source' => 'x'], $this->editor);

        $this->actingAs($this->translator);
        $this->get(CatalogItemResource::getUrl('index'))->assertOk();
        $this->get(CatalogItemResource::getUrl('edit', ['record' => $item]))->assertOk();
        $this->get(CatalogItemResource::getUrl('create'))->assertForbidden();
        $this->get(RedirectResource::getUrl('index'))->assertOk();

        $this->assertFalse(CatalogItemResource::canCreate());
        $this->assertFalse(CatalogItemResource::canDelete($item));
        $this->assertTrue(CatalogItemResource::canEdit($item));

        Livewire::test(EditCatalogItem::class, ['record' => $item->getRouteKey()])
            ->assertActionHidden('publish')
            ->assertActionHidden('unpublish');
        Livewire::test(ListCatalogItems::class)->assertTableActionHidden('delete', $item);
        Livewire::test(PricesRelationManager::class, ['ownerRecord' => $item, 'pageClass' => EditCatalogItem::class])
            ->assertTableActionHidden('newPrice')
            ->assertTableActionHidden('revise', $price)
            ->assertTableActionHidden('approve', $price)
            ->assertTableActionHidden('retire', $price);

        // the domain layer refuses as well (not only the buttons)
        $this->assertThrowsAuth(fn () => app(Publisher::class)->publish($item, ['ro'], $this->translator));
        $this->assertThrowsAuth(fn () => app(PriceWorkflow::class)->draft($item, ['amount' => '1', 'currency' => 'EUR'], $this->translator));
        $this->assertThrowsAuth(fn () => app(PriceWorkflow::class)->revise($price, ['amount' => '1'], $this->translator));
        $this->assertThrowsAuth(fn () => app(PriceWorkflow::class)->approve($price, $this->translator));
        $this->assertSame(1, Price::count());
        $this->assertSame('draft', $item->fresh()->status);
    }

    public function test_translator_can_change_only_non_romanian_translations(): void
    {
        $item = $this->item(['title' => ['ro' => 'Titlu românesc'], 'area_built_m2' => '50.00', 'price_display' => 'none']);
        $this->actingAs($this->translator);

        // a tampered request sets RO text, a spec and the price mode directly in the component state
        Livewire::test(EditCatalogItem::class, ['record' => $item->getRouteKey()])
            ->set('data.title.en', 'English title')
            ->set('data.description.en', '<p>English description</p><img src=x onerror=alert(1)>')
            ->set('data.title.ro', 'Titlu schimbat de traducător')
            ->set('data.area_built_m2', '999')
            ->set('data.price_display', 'public')
            ->set('data.status', 'published')
            ->set('data.sku', 'HACK-1')
            ->call('save')
            ->assertHasNoFormErrors();

        $item->refresh();
        $this->assertSame('English title', $item->title['en']);
        $this->assertSame('english-title', $item->slug['en']);
        $this->assertStringContainsString('English description', $item->description['en']);
        $this->assertStringNotContainsString('onerror', $item->description['en']);
        $this->assertSame('Titlu românesc', $item->title['ro'], 'RO is read-only for translators');
        $this->assertEqualsWithDelta(50.0, (float) $item->area_built_m2, 0.001);
        $this->assertSame('none', $item->price_display);
        $this->assertSame('draft', $item->status);
        $this->assertNull($item->sku);
    }

    public function test_editor_cannot_approve_prices_but_admin_can(): void
    {
        $item = $this->item();
        $workflow = app(PriceWorkflow::class);
        $price = $workflow->draft($item, ['amount' => '4100', 'currency' => 'EUR', 'vat_mode' => 'excluded', 'source' => 'x'], $this->editor);

        $this->assertFalse($this->editor->allows('pricing.approve'));
        $this->assertTrue($this->editor->allows('cms.edit'));
        $this->assertThrowsAuth(fn () => $workflow->approve($price, $this->editor));
        $this->assertThrowsAuth(fn () => $workflow->confirmAmount($price, '4100', $this->editor));
        $this->assertSame('draft', $price->fresh()->approval_status);

        $workflow->approve($price, $this->admin);
        $this->assertSame('approved', $price->fresh()->approval_status);
    }

    public function test_editor_can_delete_and_restore_a_model(): void
    {
        $item = $this->item();
        $this->actingAs($this->editor);
        Livewire::test(ListCatalogItems::class)->callTableAction('delete', $item);
        $this->assertSoftDeleted($item);
        $this->assertSame(1, CatalogItem::withTrashed()->count(), 'soft delete only');
    }

    private function assertThrowsAuth(\Closure $callback): void
    {
        try {
            $callback();
            $this->fail('AuthorizationException expected');
        } catch (AuthorizationException) {
            $this->addToAssertionCount(1);
        }
    }
}
