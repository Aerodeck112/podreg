<?php

namespace App\Http\Controllers\Cms;

use App\Domain\Cms\BlockRegistry;
use App\Domain\Cms\MediaLibrary;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Public\PageController;
use App\Models\CatalogItem;
use App\Models\Category;
use App\Models\Media;
use App\Models\Page;
use App\Models\Review;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Symfony\Component\HttpFoundation\Response;

/**
 * Draft preview for the CMS (phone / desktop iframe). Access = a temporary signed URL (30 min).
 * If the public controller exposes `preview(Request, Model)`, the REAL public template is used;
 * otherwise a neutral built-in rendering of the same data and blocks.
 */
class PreviewController extends Controller
{
    public const TYPES = ['model' => CatalogItem::class, 'pagina' => Page::class, 'categorie' => Category::class];

    public static function url(Model $entity, string $locale): string
    {
        $type = array_search($entity::class, self::TYPES, true);

        return URL::temporarySignedRoute('cms.preview', now()->addMinutes(30), ['type' => $type, 'id' => $entity->getKey(), 'locale' => $locale]);
    }

    public function show(Request $request, string $type, int $id, string $locale)
    {
        abort_unless(isset(config('podreg.locales')[$locale]), 404);
        $class = self::TYPES[$type];
        $entity = in_array(SoftDeletes::class, class_uses_recursive($class), true)
            ? $class::withTrashed()->findOrFail($id) : $class::findOrFail($id);
        app()->setLocale($locale);

        if (method_exists(PageController::class, 'preview')) {
            $response = app()->call([app(PageController::class), 'preview'], ['request' => $request, 'entity' => $entity]);
        } else {
            $response = response()->view('filament.cms.preview.entity', $this->data($entity, $locale));
        }

        return tap($response instanceof Response ? $response : response($response), function ($r) {
            $r->headers->set('X-Robots-Tag', 'noindex, nofollow');
            $r->headers->set('Cache-Control', 'no-store, private');
        });
    }

    private function data(Model $entity, string $locale): array
    {
        $blocks = collect(BlockRegistry::normalize($entity->t('blocks', $locale, false) ?: []))->where('enabled', true)->values();
        $ids = BlockRegistry::mediaIds($blocks->all());
        $reviewIds = $blocks->where('type', 'reviews')->flatMap(fn ($b) => $b['data']['review_ids'])->all();
        $media = $entity instanceof CatalogItem ? $entity->media()->with('poster')->get() : collect();

        return [
            'entity' => $entity,
            'locale' => $locale,
            'isItem' => $entity instanceof CatalogItem,
            'title' => $entity->t('title', $locale, false),
            'summary' => $entity->t('summary', $locale, false),
            'description' => $entity instanceof CatalogItem ? $entity->t('description', $locale, false) : null,
            'blocks' => $blocks,
            'blockMedia' => Media::with('poster')->whereIn('id', $ids)->get()->keyBy('id'),
            'reviews' => Review::whereIn('id', $reviewIds)->where('is_approved', true)->get()->keyBy('id'),
            'hero' => $media->first(fn ($m) => $m->pivot->collection === 'hero') ?? $media->first(fn ($m) => str_starts_with((string) $m->mime, 'image/')),
            'collections' => $media->groupBy(fn ($m) => $m->pivot->collection),
            'collectionLabels' => MediaLibrary::COLLECTIONS,
            'price' => $entity instanceof CatalogItem ? $entity->prices()->where('kind', 'base')->where('approval_status', 'approved')->orderByDesc('version')->first() : null,
            'missingTranslation' => blank($entity->t('title', $locale, false)),
        ];
    }
}
