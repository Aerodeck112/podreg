<?php

namespace Tests\Feature\Cms;

use App\Domain\Cms\PriceWorkflow;
use App\Filament\Resources\Cms\CatalogItems\Pages\EditCatalogItem;
use App\Filament\Resources\Cms\CatalogItems\RelationManagers\PricesRelationManager;
use App\Models\AuditLog;
use App\Models\Price;
use App\Support\LegacyPriceParser;
use Livewire\Livewire;

class PriceWorkflowTest extends CmsTestCase
{
    public function test_changing_an_approved_price_creates_a_new_version_and_retires_the_old_one_on_approval(): void
    {
        $item = $this->item(['price_display' => 'public']);
        $this->actingAs($this->admin);

        $rm = Livewire::test(PricesRelationManager::class, ['ownerRecord' => $item, 'pageClass' => EditCatalogItem::class]);
        $rm->callTableAction('newPrice', data: [
            'amount' => '56960', 'currency' => 'EUR', 'basis' => 'fixed', 'vat_mode' => 'excluded', 'vat_rate_percent' => '21',
            'is_from' => true, 'is_public' => true, 'delivery_terms' => 'EXW Răstolița', 'valid_until' => now()->addYear()->toDateString(), 'source' => 'Lista 2027',
        ])->assertHasNoTableActionErrors();

        $v1 = Price::firstOrFail();
        $this->assertSame(5696000, $v1->amount_minor);
        $this->assertSame(2100, $v1->vat_rate_bp);
        $this->assertSame(1, $v1->version);
        $this->assertSame('draft', $v1->approval_status);
        $this->assertSame($this->admin->id, $v1->author_id);

        $rm->callTableAction('approve', $v1);
        $this->assertSame('approved', $v1->fresh()->approval_status);

        // "modifică" on an approved price => version 2 (draft); v1 stays in force until v2 is approved
        $rm->callTableAction('revise', $v1, data: ['amount' => '58900', 'source' => 'Lista 2027 rev. B']);
        $this->assertSame(2, Price::count());
        $v2 = Price::where('version', 2)->firstOrFail();
        $this->assertSame(5890000, $v2->amount_minor);
        $this->assertSame('draft', $v2->approval_status);
        $this->assertNull($v2->approved_by);
        $this->assertSame(5696000, $v1->fresh()->amount_minor, 'an approved price is never edited in place');
        $this->assertSame('approved', $v1->fresh()->approval_status);

        $rm->callTableAction('approve', $v2);
        $this->assertSame('approved', $v2->fresh()->approval_status);
        $this->assertSame('retired', $v1->fresh()->approval_status);
        $this->assertFalse($v1->fresh()->is_public);
        $this->assertSame(1, Price::where('approval_status', 'approved')->count());

        foreach (['price.drafted', 'price.approved', 'price.version_created', 'price.retired'] as $action) {
            $this->assertTrue(AuditLog::where('action', $action)->where('user_id', $this->admin->id)->exists(), $action);
        }
    }

    public function test_ambiguous_value_cannot_be_approved_until_the_amount_is_confirmed_manually(): void
    {
        $item = $this->item();
        $parsed = LegacyPriceParser::parse('44,875 EUR');
        $price = $item->prices()->create([
            'kind' => 'base', 'amount_minor' => null, 'currency' => 'EUR', 'vat_mode' => 'unknown', 'approval_status' => 'draft',
            'raw_source_value' => $parsed['raw'], 'ambiguity' => $parsed['ambiguity'], 'source' => 'import',
        ]);
        $workflow = app(PriceWorkflow::class);

        $this->assertNotNull($workflow->approvalBlocker($price));
        try {
            $workflow->approve($price, $this->admin);
            $this->fail('ambiguous price must not be approvable');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('ambiguă', $e->getMessage());
        }
        // typing an amount in the edit form is not a confirmation
        $workflow->revise($price, ['amount' => '44875'], $this->editor);
        $this->assertNull($price->fresh()->amount_minor);
        $this->assertNotNull($price->fresh()->ambiguity);

        // the table shows it highlighted and the approve button is disabled
        $this->actingAs($this->admin);
        Livewire::test(PricesRelationManager::class, ['ownerRecord' => $item, 'pageClass' => EditCatalogItem::class])
            ->assertSee('44,875 EUR')
            ->assertSee('neconfirmat')
            ->assertTableActionDisabled('approve', $price)
            ->callTableAction('confirmAmount', $price, data: ['amount' => '44875', 'currency' => 'EUR', 'checked' => true])
            ->assertHasNoTableActionErrors()
            ->callTableAction('approve', $price);

        $price->refresh();
        $this->assertSame(4487500, $price->amount_minor);
        $this->assertNull($price->ambiguity);
        $this->assertSame('44,875 EUR', $price->raw_source_value, 'the raw legacy value is kept for traceability');
        $this->assertSame('approved', $price->approval_status);
        $this->assertTrue(AuditLog::where('action', 'price.ambiguity_confirmed')->exists());
    }

    public function test_amount_with_thousands_separator_is_rejected_instead_of_guessed(): void
    {
        $item = $this->item();
        $this->expectException(\DomainException::class);
        app(PriceWorkflow::class)->draft($item, ['amount' => '56.960', 'currency' => 'EUR'], $this->editor);
    }

    public function test_unknown_amount_and_vat_stay_null_not_zero(): void
    {
        $price = app(PriceWorkflow::class)->draft($this->item(), ['amount' => '', 'currency' => 'EUR', 'vat_rate_percent' => ''], $this->editor);
        $this->assertNull($price->amount_minor);
        $this->assertNull($price->vat_rate_bp);
        $this->assertSame('Lipsește suma.', app(PriceWorkflow::class)->approvalBlocker($price));
    }
}
