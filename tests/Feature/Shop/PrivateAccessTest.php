<?php

namespace Tests\Feature\Shop;

use App\Domain\Shop\ProofUploader;
use App\Models\OutboxMessage;
use App\Models\Shop\PaymentProof;
use App\Models\Task;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;

/** Pagina comenzii: numai cu token; dovezile: fișiere private, validate, niciodată servite public. */
class PrivateAccessTest extends ShopTestCase
{
    private const PDF = "%PDF-1.4\n1 0 obj\n<<>>\nendobj\ntrailer\n<<>>\n%%EOF\n"; // conținut minim de test

    private function pdf(string $name = 'op.pdf'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, self::PDF);
    }

    public function test_order_page_is_inaccessible_without_the_exact_token(): void
    {
        $this->makeSellable(sku: ['stock_qty' => 2]);
        $a = $this->placeOrder();
        $b = $this->placeOrder(['email' => 'altul@example.test']);
        $token = $a->accessToken();

        $res = $this->get($a->accessPath())->assertOk()
            ->assertSee($a->number)->assertSee('Datele pentru transfer bancar')->assertSee('TEST BENEFICIAR SRL')->assertSee('RO49 AAAA 1B31 0075 9384 0000')
            ->assertSee('5.000 lei')->assertSee('100.000 lei')
            ->assertSee('Încasat confirmat')
            ->assertDontSee($b->number);
        $res->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->assertStringContainsString('<meta name="referrer" content="no-referrer">', $res->getContent()); // tokenul din URL nu pleacă spre alte site-uri
        $this->assertStringContainsString('no-store', $res->headers->get('Cache-Control'));
        $this->assertStringContainsString('noindex', $res->getContent());

        // tokenul nu e stocat în clar și nu e ghicibil din număr / id
        $this->assertSame(hash('sha256', $token), $a->access_token_hash);
        $this->assertGreaterThanOrEqual(40, strlen($token));
        $this->assertStringNotContainsString($token, json_encode($a->getAttributes()));

        foreach (['/comanda/', '/comanda/'.$a->id.'/', '/comanda/'.$a->number.'/', '/comanda/'.$a->uuid.'/', '/comanda/'.substr($token, 0, -1).'x/', '/comanda/'.strrev($token).'/', '/comanda/'.$a->access_token_hash.'/'] as $url) {
            $this->get($url)->assertNotFound();
        }
        $bad = substr($token, 0, -1).'x';
        $this->get("/comanda/{$bad}/instructiuni-plata.pdf")->assertNotFound();
        Storage::fake('local');
        $this->post("/comanda/{$bad}/dovada/", ['proof' => $this->pdf()])->assertNotFound();
        $this->assertSame(0, PaymentProof::count());

        // rotirea versiunii tokenului invalidează linkul vechi
        $a->forceFill(['token_version' => 2])->save();
        $a->forceFill(['access_token_hash' => hash('sha256', $a->accessToken())])->save();
        $this->get('/comanda/'.$token.'/')->assertNotFound();
        $this->get($a->accessPath())->assertOk();
    }

    public function test_payment_instructions_pdf_requires_token_and_uses_the_order_snapshot(): void
    {
        $this->makeSellable();
        $order = $this->placeOrder();
        $res = $this->get($order->accessPath('instructiuni-plata.pdf'))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $res->getContent());
        $this->assertStringContainsString('noindex', $res->headers->get('X-Robots-Tag'));

        $html = view('pdf.order.payment_instructions', ['order' => $order])->render();
        foreach (['TEST BENEFICIAR SRL', 'RO49 AAAA 1B31 0075 9384 0000', $order->payment_reference, '5.000,00 lei', '95.000,00 lei', 'Acest document nu este factură'] as $needle) {
            $this->assertStringContainsString($needle, $html);
        }
        // proforma este oprită implicit: necesită șablon aprobat
        $this->assertFalse((bool) $this->sku->fresh()->proforma_enabled);
        $this->assertStringNotContainsString('Proformă', $this->get($order->accessPath())->getContent());
    }

    public function test_proof_upload_is_private_validated_and_never_changes_the_collected_amount(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        $this->makeSellable();
        $order = $this->placeOrder();

        $this->post($order->accessPath('dovada/'), ['proof' => $this->pdf('ordin de plata.pdf')])
            ->assertRedirect($order->accessPath().'#dovada');
        $proof = PaymentProof::first();
        $order->refresh();

        // „În verificare”, nu „Plătită”
        $this->assertSame('in_verification', $order->financial_status);
        $this->assertSame(0, $order->paid_minor);
        $this->assertSame('reserved', $order->fulfillment_status);
        $this->get($order->accessPath())->assertOk()->assertSee('În verificare')->assertSee('Încasarea se confirmă după ce suma apare în extrasul bancar.')->assertDontSee('Plătită integral');

        // fișier pe discul privat, nume generat, fără legătură cu numele original
        $this->assertSame('local', $proof->disk);
        Storage::disk('local')->assertExists($proof->path);
        $this->assertStringStartsWith('shop/proofs/'.$order->id.'/', $proof->path);
        $this->assertStringNotContainsString('ordin', $proof->path);
        $this->assertSame([], Storage::disk('public')->allFiles());
        $this->assertStringNotContainsString(public_path(), Storage::disk('local')->path($proof->path));

        // nu există nicio rută publică spre fișier
        foreach (['/storage/'.$proof->path, '/'.$proof->path, '/shop/proofs/'.$order->id.'/'.basename($proof->path)] as $url) {
            $this->assertContains($this->get($url)->status(), [301, 302, 403, 404], $url);
            $this->assertStringNotContainsString('%PDF', (string) $this->get($url)->getContent());
        }
        $this->assertStringNotContainsString($proof->path, $this->get($order->accessPath())->getContent());

        // ruta de administrare: anonim și vânzări → refuz; financiar → descărcare
        $adminUrl = route('shop.files.proof', $proof->id, false);
        $this->assertContains($this->get($adminUrl)->status(), [302, 401, 403]);
        $this->actingAs($this->sales)->get($adminUrl)->assertForbidden();
        $this->actingAs($this->finance)->get($adminUrl)->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');

        // sarcină + notificare pentru financiar
        $this->assertSame(1, Task::where('type', 'verify_payment')->count());
        $this->assertGreaterThanOrEqual(1, OutboxMessage::where('type', 'order.proof_received_internal')->count());
    }

    public function test_proof_type_size_and_count_are_validated(): void
    {
        Storage::fake('local');
        $this->makeSellable();
        $order = $this->placeOrder();
        $url = $order->accessPath('dovada/');
        $this->withoutMiddleware(ThrottleRequests::class);

        $bad = [
            UploadedFile::fake()->create('script.php', 5, 'application/x-php'),
            UploadedFile::fake()->create('pagina.html', 5, 'text/html'),
            UploadedFile::fake()->create('imagine.svg', 5, 'image/svg+xml'),
            UploadedFile::fake()->create('arhiva.zip', 5, 'application/zip'),
            UploadedFile::fake()->create('mare.pdf', 9000, 'application/pdf'), // peste 8 MB
        ];
        foreach ($bad as $file) {
            $this->post($url, ['proof' => $file])->assertRedirect();
        }
        $this->post($url, [])->assertRedirect();
        $this->assertSame(0, PaymentProof::count());
        $this->assertSame([], Storage::disk('local')->allFiles());
        $this->assertSame('awaiting_payment', $order->fresh()->financial_status);

        // conținut care nu corespunde extensiei (nume .pdf, conținut PHP) → refuzat după primii octeți
        $this->post($url, ['proof' => UploadedFile::fake()->createWithContent('dovada.pdf', '<?php echo 1;')]);
        $this->post($url, ['proof' => UploadedFile::fake()->create('gol.pdf', 20, 'application/pdf')]);
        $this->assertSame(0, PaymentProof::count());
        $this->assertSame([], Storage::disk('local')->allFiles());
        $this->assertSame('pdf', ProofUploader::sniff(self::PDF));
        $this->assertNull(ProofUploader::sniff('<svg xmlns='));

        foreach (range(1, 5) as $i) {
            $this->post($url, ['proof' => UploadedFile::fake()->image("d{$i}.jpg", 600, 400)]);
        }
        $this->assertSame(5, PaymentProof::count());
        $this->post($url, ['proof' => UploadedFile::fake()->image('d6.jpg')]);
        $this->assertSame(5, PaymentProof::count()); // limită pe comandă
    }

    public function test_cart_and_checkout_pages_are_noindex_and_admin_preview_needs_a_signed_link(): void
    {
        $this->makeSellable();
        $this->get('/cos/')->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow');

        // previzualizare admin pentru SKU-ul draft: doar cu semnătură + autentificare
        $this->sku->forceFill(['status' => 'draft', 'info_campaign_enabled' => false])->save();
        $this->get('/tiny-house-22/')->assertNotFound();
        $this->get('/shop/preview/tiny-house-22')->assertForbidden();
        $signed = URL::temporarySignedRoute('shop.preview', now()->addHour());
        $path = parse_url($signed, PHP_URL_PATH).'?'.parse_url($signed, PHP_URL_QUERY);
        $this->assertContains($this->get($path)->status(), [302, 401, 403]);
        $res = $this->actingAs($this->admin)->get($path)->assertOk()->assertSee('Previzualizare');
        $this->assertStringContainsString('noindex', $res->headers->get('X-Robots-Tag'));
    }
}
