<?php

namespace Tests\Feature\Crm;

use App\Domain\Offers\Contracts\ContractService;
use App\Domain\Offers\Contracts\ContractVariables;
use App\Domain\Offers\OfferSender;
use App\Domain\Offers\StudyFeeException;
use App\Domain\Offers\StudyFeeService;
use App\Models\Contract;
use App\Models\LeadDocument;
use App\Models\StudyFeeCredit;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpWord\IOFactory;
use PhpOffice\PhpWord\PhpWord;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Crm\Concerns\BuildsCrm;
use Tests\TestCase;

class StudyFeeAndContractTest extends TestCase
{
    use BuildsCrm, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->isolatedDisk('local');
        Settings::set('company.legal_name', 'PODREG TEST SRL', 'company');
    }

    private function contract(array $over = []): Contract
    {
        static $n = 0;

        return Contract::create($over + ['number' => 'CT-T-'.(++$n), 'origin' => 'generated', 'status' => 'generated', 'currency' => 'RON', 'total_minor' => 30000000, 'advance_minor' => 9000000]);
    }

    private function paidCredit(int $amount = 80000): StudyFeeCredit
    {
        Settings::set('crm.study_fee_confirmed', true, 'crm');
        $svc = app(StudyFeeService::class);
        $offer = $svc->createOffer($this->lead(), $amount);
        app(OfferSender::class)->send($offer);
        $svc->accept($offer->fresh());

        return $svc->verifyPayment($svc->creditFor($offer));
    }

    private function templateFile(string $body): string
    {
        $word = new PhpWord;
        $section = $word->addSection();
        foreach (explode("\n", $body) as $line) {
            $section->addText($line);
        }
        $path = tempnam(sys_get_temp_dir(), 'tpl').'.docx';
        IOFactory::createWriter($word, 'Word2007')->save($path);

        return $path;
    }

    private function docxText(string $bytes): string
    {
        $f = tempnam(sys_get_temp_dir(), 'd');
        file_put_contents($f, $bytes);
        $zip = new \ZipArchive;
        $zip->open($f);
        $xml = $zip->getFromName('word/document.xml');
        $zip->close();
        @unlink($f);

        return preg_replace('/[\x{00A0}\x{202F}\s]+/u', ' ', html_entity_decode(strip_tags(str_replace('</w:p>', "\n", $xml)), ENT_QUOTES | ENT_XML1, 'UTF-8'));
    }

    // ---------- study fee ----------

    public function test_study_fee_must_be_within_the_configured_range_and_policy_blocks_sending_until_confirmed(): void
    {
        $svc = app(StudyFeeService::class);
        $lead = $this->lead();
        foreach ([49999, 100001] as $bad) {
            try {
                $svc->createOffer($lead, $bad);
                $this->fail('Taxă în afara intervalului acceptată.');
            } catch (ValidationException $e) {
                $this->assertStringContainsString('între 500 lei și 1.000 lei', $e->getMessage());
            }
        }
        $offer = $svc->createOffer($lead, 75000);
        $this->assertSame('technical_study', $offer->type);
        $this->assertSame('RON', $offer->currency);
        $this->assertSame(75000, $offer->total_minor);
        $this->assertFalse(StudyFeeService::policy()['confirmed']); // „de confirmat”
        try {
            app(OfferSender::class)->send($offer);
            $this->fail('Oferta de studiu a fost trimisă cu politica neconfirmată.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('nu este confirmată', $e->getMessage());
        }
        $this->assertSame('draft', $offer->fresh()->status);
        $this->assertSame('pending_payment', $svc->creditFor($offer)->status);
    }

    public function test_payment_must_be_accepted_then_verified_manually_before_any_deduction(): void
    {
        Settings::set('crm.study_fee_confirmed', true, 'crm');
        $svc = app(StudyFeeService::class);
        $lead = $this->lead();
        $offer = $svc->createOffer($lead, 80000);
        $credit = $svc->creditFor($offer);
        $contract = $this->contract(['lead_id' => $lead->id]);

        $this->assertThrowsMessage(fn () => $svc->applyToContract($credit, $contract), 'plata nu a fost verificată');
        $this->assertThrowsMessage(fn () => $svc->verifyPayment($credit), 'acceptată înainte');
        app(OfferSender::class)->send($offer);
        $svc->accept($offer->fresh());
        $user = $this->staff('finance');
        $credit = $svc->verifyPayment($credit, 'OP 123 / extras 05.01', $user->id);
        $this->assertSame('available', $credit->status);
        $this->assertSame($user->id, $credit->verified_by);
        $this->assertThrowsMessage(fn () => $svc->verifyPayment($credit), 'deja verificată');
        $this->assertSame(1, $lead->activities()->where('type', 'study.paid')->count());
    }

    public function test_study_fee_is_deducted_exactly_once(): void
    {
        $svc = app(StudyFeeService::class);
        $credit = $this->paidCredit(80000);
        $c1 = $this->contract(['lead_id' => $credit->lead_id]);
        $c2 = $this->contract(['lead_id' => $credit->lead_id]);

        $credit = $svc->applyToContract($credit, $c1);
        $this->assertSame('applied', $credit->status);
        $this->assertSame(80000, $credit->applied_minor);
        $this->assertSame($c1->id, $credit->applied_contract_id);
        $this->assertNotNull($credit->applied_at);
        $this->assertSame(80000, $c1->fresh()->study_fee_deducted_minor);
        $this->assertSame(9000000 - 80000, $c1->fresh()->advanceBalanceMinor());

        // second application: same contract or another one — blocked, nothing changes
        foreach ([$c1, $c2] as $c) {
            $this->assertThrowsMessage(fn () => $svc->applyToContract($credit->fresh(), $c->fresh()), 'o singură dată');
        }
        $this->assertSame(80000, $c1->fresh()->study_fee_deducted_minor);
        $this->assertSame(0, $c2->fresh()->study_fee_deducted_minor);
        $this->assertSame(1, $credit->lead->activities()->where('type', 'study.applied')->count());
        $this->assertSame(['created', 'accepted', 'payment_verified', 'applied'], array_column($credit->fresh()->journal, 'event'));
    }

    public function test_a_contract_accepts_only_one_study_fee_and_only_from_its_own_lead(): void
    {
        $svc = app(StudyFeeService::class);
        $a = $this->paidCredit(60000);
        $contract = $this->contract(['lead_id' => $a->lead_id]);
        $svc->applyToContract($a, $contract);

        $b = $this->paidCredit(70000);
        StudyFeeCredit::whereKey($b->id)->update(['lead_id' => $a->lead_id]);
        $this->assertThrowsMessage(fn () => $svc->applyToContract($b->fresh(), $contract->fresh()), 's-a dedus deja');

        $c = $this->paidCredit(70000);
        $this->assertThrowsMessage(fn () => $svc->applyToContract($c, $this->contract(['lead_id' => $a->lead_id])), 'altei cereri');
    }

    public function test_deduction_is_limited_to_the_advance_balance(): void
    {
        $svc = app(StudyFeeService::class);
        $credit = $this->paidCredit(100000);
        $contract = $this->contract(['lead_id' => $credit->lead_id, 'advance_minor' => 60000]);
        $credit = $svc->applyToContract($credit, $contract);
        $this->assertSame(60000, $credit->applied_minor);
        $this->assertSame(0, $contract->fresh()->advanceBalanceMinor());
        $this->assertStringContainsString('limitată la soldul avansului', collect($credit->journal)->last()['note']);
        $this->assertThrowsMessage(fn () => $svc->applyToContract($credit->fresh(), $contract->fresh()), 'o singură dată'); // the remainder is not carried over
    }

    public function test_different_currencies_are_never_subtracted_and_go_to_manual_review(): void
    {
        $svc = app(StudyFeeService::class);
        $credit = $this->paidCredit(80000); // RON
        $contract = $this->contract(['lead_id' => $credit->lead_id, 'currency' => 'EUR', 'advance_minor' => 1500000]);

        $credit = $svc->applyToContract($credit, $contract);
        $this->assertSame('needs_review', $credit->status);
        $this->assertNull($credit->applied_minor);
        $this->assertSame(0, $contract->fresh()->study_fee_deducted_minor);
        $this->assertStringContainsString('Monede diferite', $credit->review_note);

        $this->assertThrowsMessage(fn () => $svc->applyReviewed($credit, $contract, 16000, ''), 'justificare');
        $credit = $svc->applyReviewed($credit, $contract->fresh(), 16000, 'Curs BNR 5,00 din 05.01.2027');
        $this->assertSame('applied', $credit->status);
        $this->assertSame(16000, $contract->fresh()->study_fee_deducted_minor); // amount decided by a human, in EUR
        $this->assertThrowsMessage(fn () => $svc->applyReviewed($credit->fresh(), $contract->fresh(), 16000, 'din nou'), 'nu este în revizuire');
    }

    // ---------- contracts ----------

    public function test_template_upload_reports_unknown_variables_and_preview_warns_about_missing_values(): void
    {
        $svc = app(ContractService::class);
        $tpl = $svc->storeTemplate($this->templateFile("Contract \${contract_number}\nClient: \${client_name}, CUI \${client_tax_id}\nTotal \${total}, avans \${advance}\nSecret: \${iban_intern}"), 'Șablon standard');
        $this->assertSame(['advance', 'client_name', 'client_tax_id', 'contract_number', 'iban_intern', 'total'], $tpl->variables);
        $this->assertSame(['iban_intern'], $tpl->unknown_variables);
        Storage::disk('local')->assertExists($tpl->path);

        $offer = $this->offer($this->standardLines());
        $p = $svc->preview($offer, $tpl, []);
        $this->assertSame(['iban_intern'], $p['unknown']);
        $this->assertEqualsCanonicalizing(['advance', 'client_tax_id', 'contract_number'], $p['missing']);
        $this->assertStringContainsString('nu este marcată ca acceptată', implode(' ', $p['warnings']));
        $this->assertSame('Ștefan Brânză', $p['values']['client_name']);

        try {
            $svc->generate($offer, $tpl, ['advance_minor' => 100000]);
            $this->fail('Contract generat dintr-o ofertă neacceptată.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('ACCEPTATĂ', $e->getMessage());
        }
        $this->assertSame(0, Contract::count());
        $this->expectException(ValidationException::class);
        $svc->storeTemplate(__FILE__, 'Nu e docx');
    }

    public static function locales(): array
    {
        return ['ro' => ['ro', '15.000,88 EUR', '4.500,26 EUR', '30%'], 'en' => ['en', '15,000.88 EUR', '4,500.26 EUR', '30%'],
            'fr' => ['fr', '15 000,88 EUR', '4 500,26 EUR', '30%'], 'bg' => ['bg', '15 000,88 EUR', '4 500,26 EUR', '30%']];
    }

    #[DataProvider('locales')]
    public function test_contract_is_generated_from_the_accepted_version_in_each_language(string $l, string $total, string $advance, string $pct): void
    {
        $svc = app(ContractService::class);
        $tpl = $svc->storeTemplate($this->templateFile("Nr. \${contract_number} / \${contract_date}\nFurnizor: \${supplier_name}\nClient: \${client_name}, \${client_address}, CUI \${client_tax_id}\nOferta \${offer_number} v\${offer_version}\nTotal: \${total}\nAvans (\${advance_percent}): \${advance}\nRest: \${balance}\nTermen: \${delivery_term}\nT1 \${tranche_1}\nT2 \${tranche_2}\nT3 \${tranche_3}\nToate: \${tranches}\nAlt: \${ceva_necunoscut}"), 'Șablon '.$l, $l);
        $offer = $this->offer($this->standardLines(), ['locale' => $l]);
        app(OfferSender::class)->send($offer);
        app(OfferSender::class)->markAccepted($offer->fresh());

        $contract = $svc->generate($offer->fresh(), $tpl, [
            'advance_minor' => 450026, 'delivery_term' => '90 de zile',
            'tranches' => [['label' => 'Avans', 'percent_bp' => 3000], ['label' => 'Livrare', 'percent_bp' => 6000], ['label' => 'Final', 'percent_bp' => 1000]],
        ]);
        $this->assertMatchesRegularExpression('/^CT-\d{4}-00001$/', $contract->number);
        $this->assertSame('generated', $contract->status);
        $this->assertSame($offer->id, $contract->offer_id);
        $this->assertSame(450026, $contract->advance_minor);
        Storage::disk('local')->assertExists($contract->document_path);

        $text = $this->docxText(Storage::disk('local')->get($contract->document_path));
        foreach ([$contract->number, 'PODREG TEST SRL', 'Ștefan Brânză', 'Târgu Mureș', $offer->number.' v1', 'Total: '.$total, "Avans ({$pct}): {$advance}", '90 de zile', ContractService::MISSING_MARK, '${ceva_necunoscut}'] as $needle) {
            $this->assertStringContainsString($needle, $text, "Lipsește din contract [{$l}]: {$needle}");
        }
        // tranches add up exactly to the total: 4500.26 + 9000.53 + 1500.09 = 15000.88
        $tr = ContractVariables::tranches(1500088, 'EUR', [['percent_bp' => 3000], ['percent_bp' => 6000], ['percent_bp' => 1000]]);
        $this->assertSame([450026, 900053, 150009], array_column($tr, 'amount_minor'));
        $this->assertSame(1500088, array_sum(array_column($tr, 'amount_minor')));
        $this->assertStringContainsString('T3 Final:', $text);
        $this->assertCount(2, $contract->warnings); // missing client_tax_id + unknown variable
        $this->assertSame(1, LeadDocument::where('kind', 'contract')->count());
        $this->assertSame(1, $offer->lead->activities()->where('type', 'contract.generated')->count());
    }

    public function test_signed_pdf_is_archived_privately_and_received_contract_is_accepted_as_pdf(): void
    {
        $svc = app(ContractService::class);
        $lead = $this->lead();
        $contract = $this->contract(['lead_id' => $lead->id]);
        $pdf = "%PDF-1.4\n% contract semnat de test\n%%EOF";

        try {
            $svc->attachSigned($contract, 'acesta nu este un pdf');
            $this->fail('A acceptat un fișier care nu e PDF.');
        } catch (ValidationException) {
        }
        $contract = $svc->attachSigned($contract, $pdf);
        $this->assertSame('signed', $contract->status);
        $this->assertSame(hash('sha256', $pdf), $contract->signed_sha256);
        Storage::disk('local')->assertExists($contract->signed_path);
        Storage::disk('public')->assertMissing($contract->signed_path);

        $received = $svc->registerReceived($lead, $pdf, null, ['currency' => 'EUR', 'total_minor' => 5000000, 'advance_minor' => 1500000]);
        $this->assertSame('received', $received->origin);
        $this->assertSame('signed', $received->status);
        $this->assertSame(2, LeadDocument::where('lead_id', $lead->id)->where('kind', 'signed_contract')->count());

        // private download: login + ability
        $this->get("/admin/crm/contracte/{$received->id}/semnat")->assertRedirect();
        $this->actingAs($this->staff('editor'))->get("/admin/crm/contracte/{$received->id}/semnat")->assertForbidden();
        $this->actingAs($this->staff('sales'))->get("/admin/crm/contracte/{$received->id}/semnat")->assertOk();
    }

    private function assertThrowsMessage(callable $fn, string $contains): void
    {
        try {
            $fn();
        } catch (StudyFeeException $e) {
            $this->assertStringContainsString($contains, $e->getMessage());

            return;
        }
        $this->fail("Excepția așteptată („{$contains}”) nu a apărut.");
    }
}
