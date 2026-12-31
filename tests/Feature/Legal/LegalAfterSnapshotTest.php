<?php

namespace Tests\Feature\Legal;

use Tests\Feature\Public\PublicTestCase;

class LegalAfterSnapshotTest extends PublicTestCase
{
    public function test_loading_the_snapshot_with_legal_keeps_the_new_terms_and_policies(): void
    {
        $this->seed();
        $this->artisan('podreg:import:load-snapshot', ['--legal' => true])->assertSuccessful();

        $html = $this->get('/termeni-si-conditii/')->assertOk()->getContent();
        $this->assertStringContainsString('PODREG SRL', $html);
        $this->assertDoesNotMatchRegularExpression('/(?<![\d.,])375(?:[.,]00)?(?![\d.,])\s*(?:EUR|€|euro|\/|pe m)/iu', $html);
        $this->get('/politica-de-cookie/')->assertOk()->assertSee('PODREG SRL');
    }
}
