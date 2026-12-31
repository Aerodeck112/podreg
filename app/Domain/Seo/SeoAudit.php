<?php

namespace App\Domain\Seo;

use App\Models\CatalogItem;
use App\Models\Category;
use App\Models\Page;
use App\View\Img;
use Illuminate\Database\Eloquent\Model;

/** Verifică titlul și descrierea fiecărei pagini publicate, așa cum ajung la Google. Doar citește. */
final class SeoAudit
{
    public const TITLE_MAX = 60;

    public const TITLE_MIN = 20;

    public const DESCRIPTION_MIN = 70;

    /** @return array{checked:int,rows:list<array{label:string,type:string,locale:string,url:?string,model:Model,issues:list<string>}>} */
    public static function run(): array
    {
        $rows = [];
        foreach (Urls::siteLocales() as $locale) {
            foreach (Category::query()->publishedIn($locale)->orderBy('position')->get() as $c) {
                $rows[] = self::row($c, 'Categorie', $locale);
            }
            foreach (CatalogItem::query()->publishedIn($locale)->with('media')->where('template', '!=', 'finished_product')->orderBy('id')->get() as $i) {
                $rows[] = self::row($i, 'Model', $locale);
            }
            foreach (Page::query()->publishedIn($locale)->orderBy('id')->get()->reject(fn ($p) => Urls::isThemeDemo($p)) as $p) {
                $rows[] = self::row($p, 'Pagină', $locale);
            }
        }
        foreach (['title' => 'Același titlu ca la', 'description' => 'Aceeași descriere ca la'] as $field => $message) {
            $groups = collect($rows)->filter(fn ($r) => filled($r[$field]))->groupBy(fn ($r) => $r['locale'].'|'.mb_strtolower($r[$field]))->filter(fn ($g) => $g->count() > 1);
            foreach ($rows as $k => $r) {
                if ($group = $groups[$r['locale'].'|'.mb_strtolower((string) $r[$field])] ?? null) {
                    $others = $group->reject(fn ($o) => $o['model']->is($r['model']))->pluck('label');
                    if ($others->isNotEmpty()) {
                        $rows[$k]['issues'][] = $message.': '.$others->take(2)->implode(', ').($others->count() > 2 ? '…' : '');
                    }
                }
            }
        }

        return ['checked' => count($rows), 'rows' => array_values(array_filter($rows, fn ($r) => $r['issues'] !== []))];
    }

    private static function row(Model $m, string $type, string $locale): array
    {
        $seo = (array) $m->t('seo', $locale, false);
        $label = trim(str_replace("\u{A0}", ' ', (string) $m->t('title', $locale)));
        $title = trim((string) ($seo['title'] ?? '')) ?: $label;
        $description = trim((string) ($seo['description'] ?? '')) ?: ($m instanceof CatalogItem ? Answers::description($m) : trim(strip_tags((string) $m->t('summary', $locale, false))));
        $issues = [];
        if (! empty($seo['noindex'])) {
            $issues[] = 'Ascunsă de Google (noindex)';
        }
        if (mb_strlen($title) > self::TITLE_MAX) {
            $issues[] = 'Titlu prea lung ('.mb_strlen($title).' caractere)';
        } elseif (mb_strlen($title) < self::TITLE_MIN) {
            $issues[] = 'Titlu prea scurt („'.$title.'”)';
        }
        if ($description === '') {
            $issues[] = 'Fără descriere scrisă pentru Google';
        } elseif (mb_strlen($description) < self::DESCRIPTION_MIN) {
            $issues[] = 'Descriere prea scurtă ('.mb_strlen($description).' caractere)';
        } elseif (str_ends_with($description, '…')) {
            $issues[] = 'Descriere tăiată la mijloc';
        }
        if ($m instanceof CatalogItem && ! Img::cover($m)) {
            $issues[] = 'Fără fotografie de copertă';
        }

        return ['label' => $label, 'type' => $type, 'locale' => $locale, 'url' => Urls::url($m, $locale), 'model' => $m, 'title' => $title, 'description' => $description, 'issues' => $issues];
    }
}
