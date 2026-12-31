<?php

namespace App\Http\Controllers\Shop;

use App\Domain\Crm\LeadIntake;
use App\Domain\Crm\LeadSubmission;
use App\Domain\Seo\Urls;
use App\Domain\Shop\CartService;
use App\Domain\Shop\LaunchOffer;
use App\Domain\Shop\ShopPdf;
use App\Domain\Shop\ShopUrl;
use App\Domain\Shop\SkuChecklist;
use App\Http\Requests\Shop\ContactRequest;
use App\Models\Shop\Sku;
use App\Support\Money;
use Illuminate\Http\Request;

class CampaignController extends ShopController
{
    public function show(Request $request)
    {
        $sku = $this->sku();

        return view('shop.campaign', $this->pageData($request, $sku, $this->mode($sku), false));
    }

    /** Previzualizare pentru admin înainte de activare: link semnat, noindex, fără trimiteri reale. */
    public function preview(Request $request)
    {
        // link semnat ȘI utilizator autentificat cu drept de administrare: pagina poate conține date nevalidate
        $user = $request->user();
        abort_unless($user && ($user->allows('shop.manage') || $user->allows('finance.view')), 403);
        $locale = array_key_exists($request->query('lang'), config('podreg.locales')) ? $request->query('lang') : 'ro';
        app()->setLocale($locale);
        $sku = $this->sku();
        $real = $this->readiness->mode($sku, $locale);
        $data = $this->pageData($request, $sku, $real === 'sales' ? 'sales' : 'info', true);
        $data['previewNotes'] = array_merge(
            $real === 'off' ? [__('Pagina NU este publică acum: datele de prezentare nu sunt toate validate sau campania informativă nu este pornită.')] : [],
            array_values($this->readiness->transferBlockers($sku, $locale)),
        );
        $data['previewPending'] = app(SkuChecklist::class)->pending($sku);

        return response()->view('shop.campaign', $data)->header('X-Robots-Tag', 'noindex, nofollow')->header('Cache-Control', 'no-store, private');
    }

    public function b2b(Request $request)
    {
        $sku = $this->sku();
        $this->mode($sku);

        return view('shop.b2b', ['sku' => $sku, 'name' => $this->displayName($sku), 'idem' => bin2hex(random_bytes(12))]);
    }

    /** Ghid descărcabil: responsabilități și fotografiile de trimis. Generat din conținutul aprobat. */
    public function guide(ShopPdf $pdf)
    {
        $sku = $this->sku();
        $this->mode($sku);
        $bytes = $pdf->render('shop.pdf.guide', ['sku' => $sku, 'name' => $this->displayName($sku), 'steps' => trans('shop.steps'), 'photos' => trans('shop.guide_photos')], __('Ghid de amplasare'));

        return response($bytes, 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="PODREG-ghid-amplasare-casa-22mp.pdf"']);
    }

    /** Cerere de informare (mod informativ) și cerere dedicată pentru pensiuni / comenzi multiple. Fără încasare. */
    public function inquiry(ContactRequest $request, LeadIntake $intake)
    {
        $sku = $this->sku();
        $this->mode($sku);
        $b2b = $request->input('kind') === 'b2b';
        $placement = Sku::PLACEMENTS[(string) $request->input('placement')] ?? null;
        $lines = array_filter([
            $b2b ? '[Pensiuni / comenzi multiple]' : '[Cerere de informare — '.$this->displayName($sku).']',
            $placement ? 'Amplasare dorită: '.$placement : null,
            $request->input('company_name') ? 'Firmă: '.$request->input('company_name') : null,
            $request->input('units') ? 'Unități dorite: '.$request->integer('units') : null,
            trim((string) $request->input('message')) ?: null,
        ]);
        $lead = $intake->submit(new LeadSubmission(
            source: $b2b ? 'tiny22_b2b' : 'tiny22_info',
            name: trim((string) $request->input('name')),
            email: $request->input('email') ?: null,
            phone: $request->input('phone') ?: null,
            location: $request->input('locality') ? mb_substr((string) $request->input('locality'), 0, 120) : null,
            country: $request->input('country'),
            message: implode("\n", $lines),
            catalogItemId: $sku->catalog_item_id,
            locale: app()->getLocale(),
            pageUrl: url()->previous(),
            utm: CartService::utm($request),
            privacyAcknowledged: true,
            marketingConsent: $request->boolean('marketing'),
            idempotencyKey: 'shop:'.$request->input('idempotency_key'),
            suspectedSpam: $request->filled('website'),
        ));

        // confirmăm înregistrarea cu referința; nu afirmăm livrarea vreunui e-mail
        return redirect()->away($b2b ? lpath('tiny-house-22/pensiuni-comenzi-multiple/').'#cerere' : $this->campaignUrl('#informare'), 303)
            ->with('shop_inquiry_ref', $lead->reference);
    }

    private function pageData(Request $request, Sku $sku, string $mode, bool $preview): array
    {
        $locale = app()->getLocale();
        $item = $sku->item;
        $price = $this->gate->publicPrice($sku);
        $cart = $preview ? null : $this->carts->current($request);
        $alternates = [];
        foreach ($sku->published_locales ?? [] as $l) {
            if (config("podreg.locales.{$l}") && in_array($l, Urls::siteLocales(), true)) {
                $alternates[$l] = ShopUrl::product($l);
            }
        }
        $name = $this->displayName($sku);
        $supply = $sku->supplyFor(1);
        $jsonLd = null;
        // Product/Offer numai cu date reale: preț aprobat și public (cu regimul TVA declarat) și disponibilitate configurată
        if (! $preview && $price) {
            $hero = $item?->mediaIn('hero')->first();
            $amount = Money::of($price['minor'], $price['currency'])->decimal();
            $vatIncluded = $price['vat_mode'] === 'included';
            $jsonLd = array_filter([
                '@context' => 'https://schema.org', '@type' => 'Product', 'name' => $name, 'sku' => $sku->code,
                'description' => $sku->c('intro'), 'image' => $hero ? [url($hero->url())] : null,
                'brand' => ['@type' => 'Brand', 'name' => 'PODREG'],
                'offers' => array_filter([
                    '@type' => 'Offer', 'url' => ShopUrl::product(), 'price' => $amount, 'priceCurrency' => $price['currency'],
                    'priceSpecification' => ['@type' => 'UnitPriceSpecification', 'price' => $amount, 'priceCurrency' => $price['currency'], 'valueAddedTaxIncluded' => $vatIncluded],
                    'availability' => match ($supply) {
                        'stock' => 'https://schema.org/InStock', 'made_to_order' => 'https://schema.org/PreOrder', default => null
                    },
                    'priceValidUntil' => $price['valid_until'],
                    'seller' => ['@id' => Urls::base().'/#organization'],
                ]),
            ]);
        }

        return [
            'sku' => $sku, 'item' => $item, 'mode' => $mode, 'preview' => $preview, 'name' => $name, 'price' => $price,
            'hero' => $item?->mediaIn('hero')->first(), 'gallery' => $item?->mediaIn('gallery') ?? collect(), 'plan' => $item?->mediaIn('plan')->first(),
            'canonical' => ShopUrl::product(), 'alternates' => $alternates, 'jsonLd' => $jsonLd,
            'cart' => $cart, 'check' => $cart?->deliveryCheck, 'idem' => bin2hex(random_bytes(12)),
            'previewNotes' => [], 'previewPending' => [],
            'launch' => app(LaunchOffer::class)->publicState($sku), 'availability' => $sku->availabilityLabel() ?: $sku->c('availability'),
            'separate' => $sku->deliverySeparate(),
        ];
    }
}
