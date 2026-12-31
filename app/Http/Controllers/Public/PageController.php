<?php

namespace App\Http\Controllers\Public;

use App\Domain\Pricing\PricingService;
use App\Domain\Seo\Answers;
use App\Domain\Seo\JsonLd;
use App\Domain\Seo\LocaleFallback;
use App\Domain\Seo\Meta;
use App\Domain\Seo\Resolver;
use App\Domain\Seo\Urls;
use App\Enums\DeliveryStage;
use App\Http\Controllers\Controller;
use App\Http\Requests\Public\LeadRequest;
use App\Models\CatalogItem;
use App\Models\Category;
use App\Models\Page;
use App\View\Content;
use App\View\Contrast;
use App\View\Img;
use App\View\ItemPresenter;
use App\View\Nav;
use Illuminate\Database\Eloquent\Model;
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
        $hero = Img::fromStatic('cabana-iarna', __('Cabană din lemn masiv cu balcon, iarna, construită de PODREG'));
        $heroLines = [];

        // Original homepage content (imported as on the old site) under the new first screen.
        $page = Page::query()->publishedIn()->where('code', 'home')->first();
        $sections = $page && $page->isPublishedIn() ? Content::sections($this->blocks($page)) : [];
        if ($sections) {
            $seo = (array) $page->t('seo', null, false);
            $meta->title = $seo['title'] ?? $meta->title;
            $meta->description = isset($seo['description']) ? $this->legacyDescription($seo['description']) : $meta->description;
            $first = $sections[0];
            if ($first['figure'] && $first['figureFirst'] && ! $first['heading']) { // the first slide of the old slider is the first screen
                array_shift($sections);
                $hero = $first['figure'];
                foreach ($first['nodes'] as $n) {
                    if ($n['t'] === 'html' && preg_match_all('#<p>(.*?)</p>#su', $n['html'], $m)) {
                        $heroLines = array_map(fn ($x) => trim(html_entity_decode(strip_tags($x))), $m[1]);
                    }
                }
            }
        }
        // The closing question with the form ends the page, after the workshop scene and the projects.
        $last = end($sections) ?: null;
        $closing = $last && collect($last['nodes'])->contains(fn ($n) => $n['t'] === 'form') ? [array_pop($sections)] : [];
        if ($hero) {
            $meta->image = $hero->absolute();
        }

        return view('public.home', [
            'meta' => $meta,
            'hero' => $hero,
            'heroLines' => $heroLines,
            'sections' => $sections,
            'closing' => $closing,
            'featured' => $items->sortByDesc('is_featured')->take(6)->values(),
            'categories' => $this->categories(),
            'projects' => $this->projectList($items)->take(4),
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
        [$h1, $sections] = $this->systemContent('configurator-cabane-lemn', $meta);

        return view('public.configurator', ['meta' => $meta, 'cfg' => config('podreg.pricing'), 'h1' => $h1, 'sections' => $sections] + $this->formState());
    }

    public function contact()
    {
        $meta = $this->systemMeta('contact', __('Contact PODREG, Răstolița, Mureș'),
            __('Scrie-ne despre proiectul tău din lemn masiv sau sună la :phone. Atelierul PODREG este în Răstolița, județul Mureș.', ['phone' => config('podreg.company.phone_display')]));
        $meta->crumb(__('Acasă'), Urls::system('home'))->crumb(__('Contact'));
        $meta->ld(JsonLd::organization());
        [$h1, $sections] = $this->systemContent('contact', $meta);

        return view('public.contact', ['meta' => $meta, 'h1' => $h1, 'sections' => $sections] + $this->formState());
    }

    /**
     * Original text of a built-in page (contact, configurator) when the CMS holds a published page with that code.
     * The page keeps its form and behaviour; only the wording comes from the CMS.
     *
     * @return array{0:?string,1:array}
     */
    private function systemContent(string $code, Meta $meta): array
    {
        $page = Page::query()->publishedIn()->where('code', $code)->first();
        $blocks = $page && $page->isPublishedIn() ? $this->blocks($page) : [];
        if (! $blocks) {
            return [null, []];
        }
        $h1 = $this->firstH1($blocks) ?? (string) $page->t('title');
        $seo = (array) $page->t('seo', null, false);
        $meta->title = $seo['title'] ?? $meta->title;
        $meta->description = isset($seo['description']) ? $this->legacyDescription($seo['description']) : $meta->description;

        return [$h1, Content::sections($blocks, ['h1' => $h1])];
    }

    /** Old-site meta description, as it was, minus raw file addresses of the old server. */
    private function legacyDescription(string $text): string
    {
        return Str::limit(trim((string) preg_replace('/\s+/u', ' ', (string) preg_replace('#https?://\S+#u', '', $text))), 160, '');
    }

    /** The first level-1 heading of an imported block list: it was the H1 of the old page. */
    private function firstH1(array $blocks): ?string
    {
        foreach ($blocks as $b) {
            if (($b['type'] ?? null) === 'rich_text' && (int) ($b['heading']['level'] ?? 0) === 1 && trim((string) ($b['heading']['text'] ?? '')) !== '') {
                return trim((string) $b['heading']['text']);
            }
        }

        return null;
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
        $meta = new Meta(__('Compară modele'), __('Pune alături modelele salvate: suprafață, camere, preț de pornire și ce include fiecare.'), Urls::abs('compara/'), [], true);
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

    /**
     * CMS draft preview (signed route of the CMS, see Cms\PreviewController): the real public template for an entity in ANY
     * state, in the requested locale, never indexable.
     */
    public function preview(Request $request, Model $entity, PricingService $pricing)
    {
        if ($entity instanceof CatalogItem) {
            $entity->loadMissing('category');
        }
        $view = match (true) {
            $entity instanceof Category => $this->category($request, $entity),
            $entity instanceof CatalogItem => $this->item($request, $entity, $pricing),
            $entity instanceof Page => $this->page($entity),
            default => abort(404),
        };
        $meta = $view->getData()['meta'] ?? null;
        if ($meta instanceof Meta) {
            $meta->noindex = true;
            $meta->alternates = [];
        }
        $locale = app()->getLocale();
        view()->share('cmsPreview', [
            'locale' => $locale,
            'published' => $entity->status === 'published' && in_array($locale, (array) $entity->published_locales, true),
            'untitled' => blank($entity->t('title', $locale, false)),
        ]);

        return response($view)->header('X-Robots-Tag', 'noindex, nofollow');
    }

    /** Catch-all: category / model / CMS page in the current locale. Unpublished-in-locale => 404 (never the homepage). */
    public function resolve(Request $request, Resolver $resolver, PricingService $pricing, string $path = '')
    {
        $locale = app()->getLocale();
        $entity = $resolver->resolve($path, $locale);
        if (! $entity && in_array($request->method(), ['GET', 'HEAD'], true)) {
            // adresă veche a aceleiași entități (ex. /en/foisor-x/ mutat sub categoria lui): 301 către adresa actuală din aceeași limbă
            $fallback = app(LocaleFallback::class);
            $legacy = $fallback->entity($path, $locale);
            $to = $legacy ? $fallback->publicUrl($legacy, $locale) : null;
            if ($to !== null && trim($to, '/') !== trim(lpath($path, $locale), '/')) {
                return redirect()->away($request->getBaseUrl().$to, 301);
            }
        }

        return match (true) {
            $entity instanceof Category => $this->category($request, $entity),
            $entity instanceof CatalogItem => $this->item($request, $entity, $pricing),
            $entity instanceof Page => $this->page($entity),
            default => abort(404),
        };
    }

    private function category(Request $request, Category $category)
    {
        $items = CatalogItem::query()->publishedIn()->with(self::ITEM_WITH)->where('category_id', $category->id)->where('template', '!=', 'finished_product')
            ->orderByDesc('is_featured')->orderBy('position')->orderBy('id')->get();
        $stage = (string) $request->query('stadiu');
        $shown = $stage !== '' ? $items->filter(fn ($i) => $i->delivery_stage?->value === $stage)->values() : $items;

        $seo = (array) $category->t('seo', null, false);
        // On the old site the category page lists its products one after another; the page name lives only in the <title>.
        $name = Nav::categoryName($category);
        $sections = Content::sections($this->blocks($category), ['h1' => $name]);
        $meta = new Meta(
            $seo['title'] ?? $name,
            $seo['description'] ?? ($category->t('summary') ?: __(':title de la PODREG, Răstolița: modele cu tipul construcției și stadiul livrării afișate separat.', ['title' => $name])),
            Urls::url($category, null, true), Urls::alternates($category), (bool) ($seo['noindex'] ?? false),
        );
        $meta->crumb(__('Acasă'), Urls::system('home'))->crumb($name);
        $images = Content::images($sections);
        if ($img = $images->first() ?? ($items->first() ? Img::cover($items->first()) : null)) {
            $meta->image = $img->absolute();
        }
        $byPath = $items->keyBy(fn ($i) => trim((string) Urls::path($i), '/'));
        // One uniform grid: the models in the order of the original list, each with its own line of text; then the ones not in that list.
        $leads = [];
        $order = [];
        $intro = [];
        foreach ($sections as $s) {
            $path = collect(Content::linkedPaths([$s]))->first(fn ($p) => isset($byPath[$p]));
            if ($path === null) {
                $intro[] = $s;

                continue;
            }
            $order[] = $byPath[$path]->id;
            $leads[$byPath[$path]->id] ??= Content::excerpt($s);
        }
        foreach ($items as $i) {
            $leads[$i->id] = ($leads[$i->id] ?? '') ?: Str::limit(trim(strip_tags((string) ($i->t('summary') ?: $i->t('description')))), 170, '…', true);
        }
        $rank = array_flip(array_values(array_unique($order)));
        $shown = $shown->sortBy(fn ($i) => $rank[$i->id] ?? PHP_INT_MAX)->values();
        $answers = $stage === '' ? Answers::forCategory($name, $items) : [];
        $meta->ld(Answers::jsonLd($answers, collect()));

        return view('public.category', [
            'meta' => $meta, 'category' => $category, 'name' => $name, 'items' => $shown, 'total' => $items->count(),
            'stages' => $items->filter(fn ($i) => ItemPresenter::stageConfirmed($i))->map(fn ($i) => $i->delivery_stage)->filter()->unique(fn ($s) => $s->value)->values(), 'activeStage' => $stage,
            'intro' => $stage === '' ? $intro : [], 'leads' => $leads, 'answers' => $answers,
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
        $blocks = $this->blocks($item);
        $h1 = $this->firstH1($blocks) ?? (string) $item->t('title');
        $sections = Content::sections($blocks, ['h1' => $h1]);
        // "Original content" mode only when the blocks ARE the page body (import: description repeats them); a model written
        // in the CMS shows its description first, with the blocks after it. Either way: one gallery, then the text once.
        $plain = fn ($v) => preg_replace('/\s+/u', '', html_entity_decode(strip_tags((string) (is_string($v) ? $v : json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)))));
        $descText = $item->t('description');
        $descStart = mb_substr($plain(is_string($descText) && preg_match('#<p>(.{40,}?)</p>#su', $descText, $m) ? $m[1] : $descText), 0, 60);
        $blocksText = $plain(collect($blocks)->map(fn ($b) => ($b['html'] ?? '').' '.($b['heading']['text'] ?? ''))->implode(' '));
        $contentMode = $sections && ($descStart === '' || str_contains($blocksText, $descStart));
        $gallery = Img::gallery($item);
        if ($gallery->isEmpty()) {
            $gallery = Content::images($sections)->unique('key')->values();
        }
        $cover = Img::cover($item) ?? $gallery->first();
        [$sections, $tours] = Content::separateMedia($sections, $gallery->pluck('key')->filter()->all());
        $url = Urls::url($item, null, true) ?? url()->current(); // no public address yet (draft preview)

        $seo = (array) $item->t('seo', null, false);
        $price = ItemPresenter::price($item, $standard);
        $area = ItemPresenter::headlineArea($item);
        $meta = new Meta(
            $seo['title'] ?? trim($item->t('title').($area ? ', '.$area['value'] : '')),
            isset($seo['description']) ? $this->legacyDescription($seo['description']) : Answers::description($item),
            $url, Urls::alternates($item), (bool) ($seo['noindex'] ?? false), $cover?->absolute(), 'product',
        );
        $meta->crumb(__('Acasă'), Urls::system('home'));
        if ($item->category && $item->category->isPublishedIn($locale)) {
            $meta->crumb(Nav::categoryName($item->category), Urls::url($item->category));
        }
        $meta->crumb((string) $item->t('title'));
        $meta->ld(JsonLd::product($item, $standard, $url, $cover?->absolute(), $locale));
        $videos = $item->media->where('kind', 'video')->values();
        foreach ($videos as $v) {
            $meta->ld(JsonLd::video($v, (string) $item->t('title'), $item->t('summary')));
        }

        $answers = Answers::forItem($item);
        $faqs = Answers::visible($item->faqs);
        $meta->ld(Answers::jsonLd($answers, $faqs));

        $template = in_array($item->template, ['premium_project', 'kit', 'case_study'], true) ? $item->template : 'premium_project';

        return view('public.item', [
            'answers' => $answers, 'faqs' => $faqs,
            'meta' => $meta, 'item' => $item, 'template' => $template, 'gallery' => $gallery, 'cover' => $cover, 'videos' => $videos, 'tours' => $tours,
            'quote' => $quote, 'standard' => $standard, 'price' => $price, 'selected' => $selected,
            'options' => $selectable->values(), 'specs' => ItemPresenter::specs($item), 'h1' => $contentMode ? $h1 : (string) $item->t('title'), 'sections' => $sections, 'contentMode' => $contentMode,
            'related' => CatalogItem::query()->publishedIn()->with(self::ITEM_WITH)->where('category_id', $item->category_id)->where('id', '!=', $item->id)
                ->where('template', '!=', 'finished_product')->orderBy('position')->orderBy('id')->limit(4)->get(),
            'quoteOpen' => $request->has('opt') || $request->has('deviz') || session()->has('lead_price_changed'),
        ] + $this->formState());
    }

    private function page(Page $page, ?string $systemName = null)
    {
        $seo = (array) $page->t('seo', null, false);
        $blocks = $this->blocks($page);
        $h1 = $this->firstH1($blocks) ?? (string) $page->t('title');
        $sections = Content::sections($blocks, ['h1' => $h1]);
        $meta = new Meta($seo['title'] ?? (string) $page->t('title'), isset($seo['description']) ? $this->legacyDescription($seo['description']) : $page->t('summary'),
            $systemName ? Urls::system($systemName, null, true) : Urls::url($page, null, true),
            $systemName ? array_intersect_key(Urls::systemAlternates($systemName), array_flip($page->published_locales ?? [])) : Urls::alternates($page),
            (bool) ($seo['noindex'] ?? false) || Urls::isThemeDemo($page));
        $meta->crumb(__('Acasă'), Urls::system('home'))->crumb((string) $page->t('title'));
        if ($img = Content::images($sections)->first()) {
            $meta->image = $img->absolute();
        }

        $faqs = $systemName === 'process' ? Answers::general() : collect();
        $meta->ld(Answers::jsonLd([], $faqs));

        return view('public.page', ['faqs' => $faqs, 'meta' => $meta, 'page' => $page, 'h1' => $h1, 'sections' => $sections] + $this->formState());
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
        $data['faqs'] = $name === 'process' ? Answers::general() : collect();
        $meta->ld(Answers::jsonLd([], $data['faqs']));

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
        return CatalogItem::query()->publishedIn()->with(self::ITEM_WITH)->where('template', '!=', 'finished_product')->orderBy('position')->orderBy('id')->get();
    }

    private function categories()
    {
        return Category::query()->publishedIn()->orderBy('position')->get();
    }

    /** Enabled blocks of the current locale only (a disabled block keeps its data but is not rendered), in one working shape. */
    private function blocks($entity): array
    {
        $blocks = $entity->t('blocks', null, false);

        return Content::flatten(is_array($blocks) ? $blocks : []);
    }

    /** Hidden anti-spam + idempotency values. old() keeps the same key after a validation error so a retry is not a new request. */
    private function formState(): array
    {
        return ['formToken' => LeadRequest::token(), 'formKey' => old('idempotency_key') ?: (string) Str::uuid()];
    }

    /** "Din atelier până la casa montată": frames come from settings (CMS) when present; photos are attached only when authentic ones exist. */
    private function scene(): array
    {
        $custom = setting('home.scene');
        if (is_array($custom) && $custom) {
            return $custom;
        }

        return [
            ['title' => __('Îmbinările'), 'text' => __('Colțurile se îmbină prin tehnici de dulgherie, cum este coada de rândunică. Aici se vede mâna meșterului.'), 'img' => 'tiny-imbinari', 'alt' => __('Colț de perete din lemn masiv cu îmbinări la o construcție PODREG')],
            ['title' => __('Premontajul'), 'text' => __('Structura este asamblată de probă în atelier, verificată și marcată, apoi pregătită pentru transport.'), 'img' => 'interior-structura', 'alt' => __('Structura acoperișului și mezaninul din lemn, văzute din interior')],
            ['title' => __('Montajul'), 'text' => __('Pe șantier, grinzile se așază în ordinea marcajelor, rând peste rând, până la cosoroabă.'), 'img' => 'montaj', 'alt' => __('Meșteri PODREG montând pereții din grinzi ai unei cabane')],
            ['title' => __('Casa'), 'text' => __('Rezultatul: o casă din lemn masiv făcută să rămână.'), 'img' => 'cabana-iarna', 'alt' => __('Cabană din lemn masiv cu balcon, iarna, într-un sat de munte')],
        ];
    }
}
