<?php

namespace Tests\Feature\Crm;

use App\Domain\Offers\OfferSender;
use App\Domain\Offers\StudyFeeService;
use App\Filament\Pages\Crm\ImportOffer;
use App\Filament\Resources\Crm\Contracts\Pages\ListContracts;
use App\Filament\Resources\Crm\ContractTemplates\Pages\ManageContractTemplates;
use App\Filament\Resources\Crm\Leads\Pages\ViewLead;
use App\Filament\Resources\Crm\Offers\Pages\ViewOffer;
use App\Models\Contract;
use App\Models\ContractTemplate;
use App\Models\Offer;
use App\Models\OfferTemplate;
use App\Models\OutboxMessage;
use App\Models\StudyFeeCredit;
use App\Support\Settings;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use PhpOffice\PhpWord\PhpWord;
use Tests\Feature\Crm\Concerns\BuildsCrm;
use Tests\TestCase;

/** The offer → contract → study-fee path driven through the admin screens (Livewire), not only through the domain services. */
class CrmWorkflowUiTest extends TestCase
{
    use BuildsCrm, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->isolatedDisk('local');
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    private function docx(string $body): UploadedFile
    {
        $word = new PhpWord;
        $word->addSection()->addText($body);
        $path = tempnam(sys_get_temp_dir(), 'tpl').'.docx';
        $word->save($path, 'Word2007');

        return UploadedFile::fake()->createWithContent('contract.docx', file_get_contents($path));
    }

    public function test_contract_template_upload_then_contract_generation_from_the_accepted_offer(): void
    {
        $this->actingAs($this->staff('sales'));
        Livewire::test(ManageContractTemplates::class)
            ->callAction('upload', ['name' => 'Contract standard', 'locale' => 'ro', 'file' => $this->docx('Client ${client_name}, total ${total}, avans ${advance}, ${necunoscuta}')])
            ->assertHasNoActionErrors();
        $template = ContractTemplate::firstOrFail();
        $this->assertSame(['necunoscuta'], $template->unknown_variables);
        Storage::disk('local')->assertExists($template->path);

        $offer = $this->offer($this->standardLines(), ['vat_mode' => 'excluded', 'vat_rate_bp' => 2100]);
        Livewire::test(ViewOffer::class, ['record' => $offer->id])->assertActionHidden('contract');   // draft: no contract
        app(OfferSender::class)->send($offer, 'client@example.test');
        Livewire::test(ViewOffer::class, ['record' => $offer->id])->assertActionHidden('contract')    // sent but not accepted
            ->callAction('accept');
        $this->assertSame('accepted', $offer->fresh()->status);

        Livewire::test(ViewOffer::class, ['record' => $offer->id])
            ->callAction('contract', ['template_id' => $template->id, 'advance' => '5000,00', 'delivery_term' => '12 săptămâni'])->assertHasNoActionErrors();
        $contract = Contract::firstOrFail();
        $this->assertSame($offer->id, $contract->offer_id);
        $this->assertSame(500000, $contract->advance_minor);
        $this->assertSame($offer->fresh()->total_minor, $contract->total_minor);
        $this->assertNotEmpty($contract->warnings, 'the unknown variable is reported');
        Storage::disk('local')->assertExists($contract->document_path);
        $this->get(route('crm.files.contract', [$contract, 'document']))->assertOk();

        Livewire::test(ListContracts::class)->assertCanSeeTableRecords([$contract])
            ->callTableAction('attachSigned', $contract, ['file' => UploadedFile::fake()->createWithContent('semnat.pdf', "%PDF-1.4\nsemnat")]);
        $this->assertSame('signed', $contract->fresh()->status);
        Livewire::test(ListContracts::class)
            ->callTableAction('attachSigned', $contract, ['file' => UploadedFile::fake()->createWithContent('fals.pdf', 'not a pdf')]);
        $this->assertSame(1, $contract->lead->documents()->where('kind', 'signed_contract')->count(), 'a file that is not a PDF is refused');
    }

    public function test_study_fee_offer_is_blocked_until_policy_is_confirmed_then_deducted_once_from_the_ui(): void
    {
        $this->actingAs($this->staff('sales'));
        $lead = $this->lead();

        Livewire::test(ViewLead::class, ['record' => $lead->id])->callAction('createStudyOffer', ['amount' => '800'])->assertHasNoActionErrors();
        $study = Offer::where('type', 'technical_study')->firstOrFail();
        $this->assertSame(80000, StudyFeeCredit::firstOrFail()->amount_minor);

        // policy „de confirmat": sending is refused with a message, nothing is queued, the draft stays editable
        Livewire::test(ViewOffer::class, ['record' => $study->id])->assertSee('de confirmat')->callAction('send', ['recipient' => 'client@example.test']);
        $this->assertFalse($study->fresh()->isLocked());
        $this->assertSame(0, OutboxMessage::where('type', 'offer.sent')->count());

        Settings::set('crm.study_fee_confirmed', true, 'crm');
        Livewire::test(ViewOffer::class, ['record' => $study->id])->callAction('send', ['recipient' => 'client@example.test']);
        $this->assertTrue($study->fresh()->isLocked());
        Livewire::test(ViewOffer::class, ['record' => $study->id])->callAction('accept')->assertActionHidden('verifyStudyPayment'); // sales cannot confirm money
        $this->assertSame('pending_payment', StudyFeeCredit::first()->status);

        $this->actingAs($this->staff('finance'));
        Livewire::test(ViewOffer::class, ['record' => $study->id])->callAction('verifyStudyPayment', ['note' => 'Extras 03.01, ref. ST-1'])->assertHasNoActionErrors();
        $this->assertSame('available', StudyFeeCredit::first()->status);

        // main offer accepted → contract in RON with advance → deduct once
        $this->actingAs($this->staff('sales'));
        $main = $this->offer($this->standardLines(), ['currency' => 'RON'], $lead);
        app(OfferSender::class)->send($main, 'client@example.test');
        app(OfferSender::class)->markAccepted($main->fresh());
        $contract = Contract::create(['number' => 'CT-T-1', 'lead_id' => $lead->id, 'offer_id' => $main->id, 'origin' => 'generated', 'status' => 'generated', 'currency' => 'RON',
            'total_minor' => $main->fresh()->total_minor, 'advance_minor' => 500000, 'disk' => 'local']);

        $page = Livewire::test(ViewOffer::class, ['record' => $main->id])->assertSee('Deduce taxa de studiu');
        $page->call('applyStudyFee', $contract->id);
        $page->call('applyStudyFee', $contract->id); // second click
        $this->assertSame(80000, $contract->fresh()->study_fee_deducted_minor);
        $this->assertSame(420000, $contract->fresh()->advanceBalanceMinor());
        $this->assertSame('applied', StudyFeeCredit::first()->status);
        $this->assertNull(app(StudyFeeService::class)->creditFor($main));
    }

    public function test_import_page_maps_a_csv_shows_differences_and_creates_a_draft_that_keeps_them(): void
    {
        $this->actingAs($this->staff('sales'));
        $lead = $this->lead();
        $csv = "Cod;Denumire;UM;Cantitate;Pret unitar;Valoare\nA1;Perete lemn;m2;10;100,50;1005,00\nA2;Acoperis;buc;2;250,00;600,00\n";

        $page = Livewire::test(ImportOffer::class)
            ->fillForm(['lead_id' => $lead->id, 'currency' => 'EUR', 'mode' => 'file', 'declared_total' => '1605,00', 'file' => UploadedFile::fake()->createWithContent('deviz.csv', $csv)])
            ->call('readSource')->assertHasNoErrors();
        $analysis = $page->get('analysis');
        $this->assertCount(2, $analysis['lines']);
        $this->assertSame(150500, $analysis['computed_total_minor']);
        $this->assertFalse($analysis['total_matches']);
        $page->assertSee('NU corespunde')->assertSee('Rândul 3');

        $page->call('import');
        $offer = Offer::where('lead_id', $lead->id)->firstOrFail();
        $this->assertSame('draft', $offer->status);
        $this->assertSame(150500, $offer->subtotal_minor, 'the computed value is used; the file total is reported, not silently adopted');
        $this->assertCount(2, $offer->meta['import']['issues']);
        Livewire::test(ViewOffer::class, ['record' => $offer->id])->assertSee('diferențe semnalate la import');
    }

    public function test_import_from_pasted_text_creates_lines_that_must_be_validated_before_sending(): void
    {
        $this->actingAs($this->staff('sales'));
        $lead = $this->lead();
        Livewire::test(ImportOffer::class)
            ->fillForm(['lead_id' => $lead->id, 'currency' => 'EUR', 'mode' => 'text', 'text' => "1. Pereti exteriori lemn 10 m2 100,50 1005,00\n2. Acoperis complet 2 buc 250,00 500,00\nTotal 1505,00"])
            ->call('readSource')->assertSee('de validat')->call('import');
        $offer = Offer::where('lead_id', $lead->id)->firstOrFail();
        $this->assertTrue($offer->meta['import']['needs_validation']);

        Livewire::test(ViewOffer::class, ['record' => $offer->id])->callAction('send', ['recipient' => 'client@example.test']);
        $this->assertFalse($offer->fresh()->isLocked(), 'unvalidated proposals cannot be sent');
        Livewire::test(ViewOffer::class, ['record' => $offer->id])->callAction('markValidated');
        Livewire::test(ViewOffer::class, ['record' => $offer->id])->callAction('send', ['recipient' => 'client@example.test']);
        $this->assertTrue($offer->fresh()->isLocked());
    }

    public function test_duplicate_and_save_as_template_from_the_offer_card(): void
    {
        $this->actingAs($this->staff('sales'));
        $offer = $this->offer($this->standardLines());
        Livewire::test(ViewOffer::class, ['record' => $offer->id])->callAction('duplicate');
        $this->assertSame(2, Offer::count());
        $this->assertNotSame($offer->number, Offer::latest('id')->first()->number);

        Livewire::test(ViewOffer::class, ['record' => $offer->id])->callAction('saveAsTemplate', ['name' => 'Șablon casă 100 m²']);
        $this->assertCount(4, OfferTemplate::where('name', 'Șablon casă 100 m²')->firstOrFail()->items);
    }
}
