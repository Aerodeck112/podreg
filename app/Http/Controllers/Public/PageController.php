<?php

namespace App\Http\Controllers\Public;

use App\Domain\Pricing\PricingService;
use App\Domain\Seo\JsonLd;
use App\Domain\Seo\Meta;
use App\Domain\Seo\Resolver;
use App\Domain\Seo\Urls;
use App\Enums\DeliveryStage;
use App\Http\Controllers\Controller;
use App\Http\Requests\Public\LeadRequest;
use App\Models\CatalogItem;
use App\Models\Category;
use App\Models\Page;
use App\View\Contrast;
use App\View\Img;
use App\View\ItemPresenter;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Server-rendered public pages. Every page: one H1, own title/description/canonical, hreflang only between published equivalents. */
class PageController extends Controller
{
    private const ITEM_WITH = ['media', 'prices', 'options.prices', 'package', 'category'];

    public function home(Request $request)
    {
        $items = $this->items();
        $meta = $this->systemMeta('home', __('Case din lemn masiv, făcute în Răstolița'),
            __('PODREG, afacere de familie din Răstolița, Mureș: case și cabane din lemn masiv pe proiectul tău, kituri pentru automontaj și proiecte livrate în Europa.'));
        $meta->ld(JsonLd::organization());
        if ($hero = Img::fromStatic('cabana-iarna')) {
            $meta->image = $hero->absolute();
        }

        return view('public.home', [
            'meta' => $meta,
            'featured' => $items->sortByDesc('is_featured')->take(6)->values(),
            'categories' => $this->categories(),
            'projects' => $this->projectList($items)->take(6),
            'tinyActive' => (bool) setting('tiny22.campaign_active', false),
            'tinyUrl' => setting('tiny22.url'),
            'scene' => $this->scene(),
        ] + $this->formState());
    }

    public function projects(Request $request)
    {
        $all = $this->projectList($this->items());
        $country = strtoupper((string) $request->query('tara'));
        $type = (string) $request->query('tip');
        $list = $all
            ->when($country !== '', fn ($c) => $c->filter(fn ($i) => $i->project_country === $country))
            ->when($type !== '', fn ($c) => $c->filter(fn ($i) => $i->construction_type?->value === $type))->values();

        $meta = $this->systemMeta('projects', __('Proiecte din lemn masiv realizate în România și în Europa'),
            __('Lucrări PODREG documentate: case, cabane și construcții din lemn masiv, cu țara, anul și specificul tehnic al fiecărei lucrări.'));
        $meta->crumb(__('Acasă'), Urls::system('home'))->crumb(__('Proiecte'));

        return view('public.projects', [
            'meta' => $meta,
            'projects' => $list,
            'countries' => $all->pluck('project_country')->filter()->unique()->sort()->values(),
            'types' => $all->map(fn ($i) => $i->construction_type)->filter()->unique(fn ($t) => $t->value)->values(),
            'activeCountry' => $country, 'activeType' => $type,
            'pins' => $all->filter(fn ($i) => $i->location_verified && $i->lat !== null && $i->lng !== null)
                ->map(fn ($i) => ['title' => $i->t('title'), 'lat' => (float) $i->lat, 'lng' => (float) $i->lng, 'url' => Urls::url($i)])->values(),
        ]);
    }

    public function configurator()
    {
        $meta = $this->systemMeta('configurator', __('Configurator cabane și case din lemn: estimare gratuită pe e-mail'),
            __('Alege suprafața construită între 10 și 300 m² și primești pe e-mail o estimare orientativă pentru pachetul de automontaj, fără obligații.'));
        $meta->crumb(__('Acasă'), Urls::system('home'))->crumb(__('Configurator'));

        return view('public.configurator', ['meta' => $meta, 'cfg' => config('podreg.pricing')] + $this->formState());
    }

    public function contact()
    {
        $meta = $this->systemMeta('contact', __('Contact PODREG, Răstolița, Mureș'),
            __('Scrie-ne despre proiectul tău din lemn masiv sau sună la :phone. Atelierul PODREG este în Răstolița, județul Mureș.', ['phone' => config('podreg.company.phone_display')]));
        $meta->crumb(__('Acasă'), Urls::system('home'))->crumb(__('Contact'));
        $meta->ld(JsonLd::organization());

        return view('public.contact', ['meta' => $meta] + $this->formState());
    }

    public function process()
    {
        return $this->cmsOr('process', 'public.process', __('Cum ajungi de la estimare la contract'),
            __('Procesul PODREG pentru proiecte personalizate: estimare gratuită, planuri, studiu tehnico-financiar, deviz detaliat și contract.'), __('Proces'));
    }

    public function services()
    {
        return $this->cmsOr('services', 'public.services', __('Servicii PODREG: de la proiect la casa din lemn'),
            __('Ce face PODREG: producție în atelierul din Răstolița, premontaj, kituri pentru automontaj și analiză tehnică pentru proiecte personalizate.'), __('Servicii'),
            ['categories' => $this->categories()]);
    }

    public function about()
    {
        return $this->cmsOr('about', 'public.about', __('Despre PODREG: familie, lemn și meserie din 1994'),
            __('PODREG este o afacere de familie din Răstolița, județul Mureș, care construiește din lemn masiv din 1994.'), __('Despre noi'));
    }

    public function compare(Request $request)
    {
        $ids = array_slice(array_values(array_unique(array_filter(array_map('intval', explode(',', (string) $request->query('m')))))), 0, 3);
        $items = CatalogItem::query()->publishedIn()->with(self::ITEM_WITH)->whereIn('id', $ids)->get()
            ->sortBy(fn ($i) => array_search($i->id, $ids))->values();
        $meta = new Meta(__('Compară modele'), null, Urls::abs('compara/'), [], true);
        $meta->crumb(__('Acasă'), Urls::system('home'))->crumb(__('Compară modele'));
        $keys = [];
        foreach ($items as $i) {
            foreach (ItemPresenter::specs($i) as $row) {
                $keys[$row['key']] = $row['label'];
            }
        }

        return view('public.compare', ['meta' => $meta, 'items' => $items, 'keys' => $keys]);
    }

    public function styleguide()
    {
        abort_unless(! app()->environment('production') || auth()->check(), 404);

        return view('public.styleguide', ['meta' => new Meta('Ghid de stil', null, null, [], true), 'pairs' => Contrast::pairs()] + $this->formState());
    }

    /** Catch-all: category / model / CMS page in the current locale. Unpublished-in-locale => 404 (never the homepage). */
    public function resolve(Request $request, Resolver $resolver, PricingService $pricing, string $path = '')
    {
        $entity = $resolver->resolve($path, app()->getLocale());

        return match (true) {
            $entity instanceof Category => $this->category($request, $entity),
            $entity instanceof CatalogItem => $this->item($request, $entity, $pricing),
            $entity instanceof Page => $this->page($entity),
            default => abort(404),
        };
    }

    private function category(Request $request, Category $category)
    {
        $items = CatalogItem::query()->publishedIn()->with(self::ITEM_WITH)->where('category_id', $category->id)
            ->orderByDesc('is_featured')->orderBy('position')->orderBy('id')->get();
        $stage = (string) $request->query('stadiu');
        $shown = $stage !== '' ? $items->filter(fn ($i) => $i->delivery_stage?->value === $stage)->values() : $items;

        $seo = (array) $category->t('seo', null, false);
        $meta = new Meta(
            $seo['title'] ?? (string) $category->t('title'),
            $seo['description'] ?? ($category->t('summary') ?: __(':title de la PODREG, Răstolița: modele cu tipul construcției și stadiul livrării afișate separat.', ['title' => $category->t('title')])),
            Urls::url($category, null, true), Urls::alternates($category), (bool) ($seo['noindex'] ?? false),
        );
        $meta->crumb(__('Acasă'), Urls::system('home'))->crumb((string) $category->t('title'));
        if ($items->first() && ($img = Img::cover($items->first()))) {
            $meta->image = $img->absolute();
        }

        return view('public.category', [
            'meta' => $meta, 'category' => $category, 'items' => $shown, 'total' => $items->count(),
            'stages' => $items->map(fn ($i) => $i->delivery_stage)->filter()->unique(fn ($s) => $s->value)->values(), 'activeStage' => $stage,
            'blocks' => $this->blocks($category),
        ]);
    }

    private function item(Request $request, CatalogItem $item, PricingService $pricing)
    {
        $item->load(self::ITEM_WITH + [5 => 'faqs', 6 => 'reviews']);
        $locale = app()->getLocale();
        $selectable = $item->options->where('is_active', true)->where('kind', '!=', 'included');
        $selected = array_values(array_intersect(array_map('intval', (array) old('option_ids', $request->query('opt', []))), $selectable->pluck('id')->all()));
        try {
            $quote = $pricing->quoteForItem($item, $selected, null, $locale)->toPublicArray($locale);
        } catch (ValidationException) {
            $selected = [];
            $quote = $pricing->quoteForItem($item, [], null, $locale)->toPublicArray($locale);
        }
        $standard = ItemPresenter::quote($item);
        $gallery = Img::gallery($item);
        $cover = Img::cover($item);
        $url = Urls::url($item, null, true);

        $seo = (array) $item->t('seo', null, false);
        $price = ItemPresenter::price($item, $standard);
        $area = ItemPresenter::headlineArea($item);
        $autoDesc = trim(($item->t('summary') ?: $item->t('title')).' '.($price['state'] === 'public' ? Str::ucfirst($price['label']).' '.$price['vat'].($price['terms'] ? ', '.$price['terms'] : '').'.' : ''));
        $meta = new Meta(
            $seo['title'] ?? trim($item->t('title').($area ? ', '.$area['value'] : '')),
            $seo['description'] ?? $autoDesc,
            $url, Urls::alternates($item), (bool) ($seo['noindex'] ?? false), $cover?->absolute(), 'product',
        );
        $meta->crumb(__('Acasă'), Urls::system('home'));
        if ($item->category && $item->category->isPublishedIn($locale)) {
            $meta->crumb((string) $item->category->t('title'), Urls::url($item->category));
        }
        $meta->crumb((string) $item->t('title'));
        $meta->ld(JsonLd::product($item, $standard, $url, $cover?->absolute(), $locale));
        $videos = $item->media->where('kind', 'video')->values();
        foreach ($videos as $v) {
            $meta->ld(JsonLd::video($v, (string) $item->t('title'), $item->t('summary')));
        }

        $template = in_array($item->template, ['premium_project', 'kit', 'case_study'], true) ? $item->template : 'premium_project';

        return view('public.item', [
            'meta' => $meta, 'item' => $item, 'template' => $template, 'gallery' => $gallery, 'cover' => $cover, 'videos' => $videos,
            'quote' => $quote, 'standard' => $standard, 'price' => $price, 'selected' => $selected,
            'options' => $selectable->values(), 'specs' => ItemPresenter::specs($item), 'blocks' => $this->blocks($item),
            'related' => CatalogItem::query()->publishedIn()->with(self::ITEM_WITH)->where('category_id', $item->category_id)->where('id', '!=', $item->id)->limit(3)->get(),
            'quoteOpen' => $request->has('opt') || $request->has('deviz') || session()->has('lead_price_changed'),
        ] + $this->formState());
    }

    private function page(Page $page, ?string $systemName = null)
    {
        $seo = (array) $page->t('seo', null, false);
        $meta = new Meta($seo['title'] ?? (string) $page->t('title'), $seo['description'] ?? $page->t('summary'),
            $systemName ? Urls::system($systemName, null, true) : Urls::url($page, null, true),
            $systemName ? array_intersect_key(Urls::systemAlternates($systemName), array_flip($page->published_locales ?? [])) : Urls::alternates($page),
            (bool) ($seo['noindex'] ?? false));
        $meta->crumb(__('Acasă'), Urls::system('home'))->crumb((string) $page->t('title'));

        return view('public.page', ['meta' => $meta, 'page' => $page, 'blocks' => $this->blocks($page)] + $this->formState());
    }

    private function cmsOr(string $name, string $view, string $title, string $description, string $crumb, array $data = [])
    {
        $page = Page::query()->publishedIn()->where('code', Urls::SYSTEM_PAGE_CODES[$name])->first();
        if ($page && $page->isPublishedIn() && ! empty($page->t('blocks', null, false))) {
            return $this->page($page, $name);
        }
        abort_unless(in_array(app()->getLocale(), Urls::siteLocales(), true), 404);
        $meta = $this->systemMeta($name, $title, $description);
        $meta->crumb(__('Acasă'), Urls::system('home'))->crumb($crumb);

        return view($view, ['meta' => $meta] + $data + $this->formState());
    }

    private function systemMeta(string $name, string $title, string $description): Meta
    {
        return new Meta($title, $description, Urls::system($name, null, true), Urls::systemAlternates($name));
    }

    private function projectList($items)
    {
        return $items->filter(fn (CatalogItem $i) => $i->delivery_stage === DeliveryStage::ExecutedProject || $i->project_country)->values();
    }

    private function items()
    {
        return CatalogItem::query()->publishedIn()->with(self::ITEM_WITH)->orderBy('position')->orderBy('id')->get();
    }

    private function categories()
    {
        return Category::query()->publishedIn()->orderBy('position')->get();
    }

    /** Enabled blocks of the current locale only (a disabled block keeps its data but is not rendered). */
    private function blocks($entity): array
    {
        $blocks = $entity->t('blocks', null, false);

        return array_values(array_filter(is_array($blocks) ? $blocks : [], fn ($b) => is_array($b) && isset($b['type']) && ($b['enabled'] ?? true)));
    }

    /** Hidden anti-spam + idempotency values. old() keeps the same key after a validation error so a retry is not a new request. */
    private function formState(): array
    {
        return ['formToken' => LeadRequest::token(), 'formKey' => old('idempotency_key') ?: (string) Str::uuid()];
    }

    /** "De la buștean la casă": frames come from settings (CMS) when present; photos are attached only when authentic ones exist. */
    private function scene(): array
    {
        $custom = setting('home.scene');
        if (is_array($custom) && $custom) {
            return $custom;
        }

        return [
            ['title' => __('Bușteanul'), 'text' => __('Lemnul de rășinoase ajunge în curtea atelierului din Răstolița și este sortat după calitate și destinație.'), 'img' => null],
            ['title' => __('Debitarea'), 'text' => __('Buștenii sunt debitați în grinzi. Secțiunea se alege după rolul fiecărui element în structură.'), 'img' => null],
            ['title' => __('Profilarea'), 'text' => __('Grinzile sunt profilate, astfel încât pereții din lemn masiv să se așeze strâns, rând peste rând.'), 'img' => null],
            ['title' => __('Îmbinările'), 'text' => __('Colțurile se îmbină prin tehnici de dulgherie, cum este coada de rândunică. Aici se vede mâna meșterului.'), 'img' => 'tiny-imbinari', 'alt' => __('Colț de perete din lemn masiv cu îmbinări la o construcție PODREG')],
            ['title' => __('Premontajul'), 'text' => __('Structura este asamblată de probă în atelier, verificată și marcată, apoi pregătită pentru transport.'), 'img' => 'interior-structura', 'alt' => __('Structura acoperișului și mezaninul din lemn, văzute din interior')],
            ['title' => __('Casa'), 'text' => __('Pe șantier, elementele se montează în ordinea marcajelor. Rezultatul: o casă din lemn masiv făcută să rămână.'), 'img' => 'cabana-iarna', 'alt' => __('Cabană din lemn masiv cu balcon, iarna, într-un sat de munte')],
        ];
    }
}
