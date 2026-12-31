<?php

namespace App\Domain\Seo;

use App\Models\CatalogItem;
use App\Models\Faq;
use App\View\ItemPresenter;
use Illuminate\Support\Collection;

/**
 * Răspunsuri scurte, afișate în pagină, pentru cititori și pentru asistenții AI.
 * Cele despre preț și suprafață sunt compuse din fișa modelului și din PricingService: nu pot rămâne în urmă și nu conțin
 * nimic în plus față de pagină. O dată necunoscută înseamnă că întrebarea lipsește.
 */
final class Answers
{
    /** @return list<array{q:string,a:string}> a = text simplu */
    public static function forItem(CatalogItem $item): array
    {
        $name = self::name($item);
        $out = [];
        $price = ItemPresenter::price($item);
        if ($price['state'] === 'public') {
            $out[] = ['q' => __('Cât costă :name?', ['name' => $name]),
                'a' => ($price['from'] ? __('Prețul afișat pornește de la :sum, :vat.', ['sum' => $price['amount'], 'vat' => $price['vat']]) : __('Prețul afișat este :sum, :vat.', ['sum' => $price['amount'], 'vat' => $price['vat']]))
                    .($price['terms'] ? ' '.__('Condiția de livrare: :terms.', ['terms' => $price['terms']]) : '')
                    .' '.__('Suma finală se stabilește prin ofertă, după configurația aleasă și locul construcției.')];
        }
        $areas = array_filter([
            $item->area_built_m2 !== null ? __(':m construiți', ['m' => ItemPresenter::m2($item->area_built_m2)]) : null,
            $item->area_useful_m2 !== null ? __(':m utili', ['m' => ItemPresenter::m2($item->area_useful_m2)]) : null,
        ]);
        if ($areas) {
            $out[] = ['q' => __('Ce suprafață are :name?', ['name' => $name]), 'a' => $name.': '.implode(', ', $areas).'.'];
        }

        return $out;
    }

    /**
     * @param  Collection<int,CatalogItem>  $items
     * @return list<array{q:string,a:string}>
     */
    public static function forCategory(string $category, Collection $items): array
    {
        $out = [];
        $priced = $items->map(fn ($i) => ['item' => $i, 'price' => ItemPresenter::price($i), 'q' => ItemPresenter::quote($i)])
            ->filter(fn ($r) => $r['price']['state'] === 'public' && ! empty($r['q']['known_minor']));
        $lines = [];
        // monedele și regimurile de TVA nu se compară între ele
        foreach ($priced->groupBy(fn ($r) => $r['q']['currency'].'|'.$r['price']['vat']) as $group) {
            if ($group->count() < 2) {
                continue;
            }
            $sorted = $group->sortBy(fn ($r) => $r['q']['known_minor'])->values();
            [$low, $high] = [$sorted->first(), $sorted->last()];
            $lines[] = __('Prețurile afișate pornesc de la :low (:a) și ajung la :high (:b), :vat.', ['low' => $low['price']['amount'], 'a' => self::name($low['item']),
                'high' => $high['price']['amount'], 'b' => self::name($high['item']), 'vat' => $low['price']['vat']]);
        }
        if ($lines) {
            $out[] = ['q' => __('Cât costă modelele din categoria „:name”?', ['name' => $category]),
                'a' => implode(' ', $lines).' '.__('Fiecare pagină de model arată ce cuprinde prețul.')];
        }
        $areas = $items->filter(fn ($i) => $i->area_built_m2 !== null)->sortBy(fn ($i) => (float) $i->area_built_m2)->values();
        if ($areas->count() > 1) {
            [$min, $max] = [$areas->first(), $areas->last()];
            $out[] = ['q' => __('Ce suprafețe au modelele din categoria „:name”?', ['name' => $category]),
                'a' => __('Între :min (:a) și :max (:b), suprafață construită.', ['min' => ItemPresenter::m2($min->area_built_m2), 'a' => self::name($min), 'max' => ItemPresenter::m2($max->area_built_m2), 'b' => self::name($max)])];
        }

        return $out;
    }

    /** Descrierea pentru Google când nimeni nu a scris una: numai fapte din fișă, cu prețul curent. */
    public static function description(CatalogItem $item): string
    {
        $price = ItemPresenter::price($item);
        $area = ItemPresenter::headlineArea($item);
        $public = $price['state'] === 'public';
        $facts = array_filter([$area ? $area['value'].' '.$area['suffix'] : null, $public ? $price['label'].' '.$price['vat'] : null]);

        return self::name($item).($facts ? ': '.implode(', ', $facts) : '').'. '
            .($public ? __('Realizare PODREG, Răstolița. Vezi fotografii, detalii și devizul orientativ.') : __('Realizare PODREG, Răstolița. Vezi fotografiile și cere o ofertă.'));
    }

    /** Întrebările generale active, traduse în limba curentă. @return Collection<int,Faq> */
    public static function general(): Collection
    {
        return self::visible(Faq::query()->whereNull('subject_id')->where('is_active', true)->orderBy('position')->get());
    }

    /** @param Collection<int,Faq> $faqs @return Collection<int,Faq> */
    public static function visible(Collection $faqs): Collection
    {
        return $faqs->filter(fn (Faq $f) => $f->is_active && filled($f->t('question', null, false)) && filled($f->t('answer', null, false)))->values();
    }

    /**
     * FAQPage din întrebările vizibile pe pagină. Google nu mai afișează acest tip ca rezultat îmbogățit (mai 2026);
     * marcajul rămâne util altor motoare și nu promite nimic în plus.
     *
     * @param  list<array{q:string,a:string}>  $auto
     * @param  Collection<int,Faq>  $faqs
     */
    public static function jsonLd(array $auto, Collection $faqs): ?array
    {
        $all = [...$auto, ...$faqs->map(fn (Faq $f) => ['q' => (string) $f->t('question'), 'a' => (string) Meta::clip($f->t('answer'), 5000)])->all()];
        if (! $all) {
            return null;
        }

        return ['@context' => 'https://schema.org', '@type' => 'FAQPage', 'mainEntity' => array_map(fn ($x) => [
            '@type' => 'Question', 'name' => $x['q'], 'acceptedAnswer' => ['@type' => 'Answer', 'text' => $x['a']],
        ], array_values($all))];
    }

    private static function name(CatalogItem $item): string
    {
        return trim(preg_replace('/\s+/u', ' ', str_replace("\u{A0}", ' ', (string) $item->t('title'))));
    }
}
