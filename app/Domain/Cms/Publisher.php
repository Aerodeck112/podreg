<?php

namespace App\Domain\Cms;

use App\Models\CatalogItem;
use App\Models\Category;
use App\Models\Page;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

/** Per-locale publication. Rule: never publish an incomplete translation. */
final class Publisher
{
    /** fields that must be filled in a locale before it can be published */
    private const REQUIRED = [
        CatalogItem::class => ['title' => 'titlul', 'slug' => 'adresa (slug)', 'description' => 'descrierea'],
        Page::class => ['title' => 'titlul', 'slug' => 'adresa (slug)'],
        Category::class => ['title' => 'titlul', 'slug' => 'adresa (slug)'],
    ];

    /** @return list<string> human names of what is missing in this locale */
    public function missing(Model $model, string $locale): array
    {
        $missing = [];
        foreach (self::REQUIRED[$model::class] ?? ['title' => 'titlul'] as $field => $label) {
            $value = $model->t($field, $locale, false);
            if (blank(is_string($value) ? trim(strip_tags($value)) : $value)) {
                $missing[] = $label;
            }
        }
        // content already translated in RO must also exist in the other language
        if ($locale !== config('podreg.default_locale')) {
            foreach (['summary' => 'rezumatul', 'blocks' => 'blocurile de conținut'] as $field => $label) {
                if (filled($model->t($field, config('podreg.default_locale'), false)) && blank($model->t($field, $locale, false))) {
                    $missing[] = $label;
                }
            }
        }
        if (filled($slug = $model->t('slug', $locale, false)) && $this->slugTaken($model, $locale, (string) $slug)) {
            $missing[] = 'o adresă (slug) unică — „'.$slug.'” este deja folosită';
        }

        return $missing;
    }

    /**
     * @param  list<string>  $locales
     *
     * @throws ValidationException|AuthorizationException
     */
    public function publish(Model $model, array $locales, User $user): Model
    {
        if (! $user->allows('cms.publish')) {
            throw new AuthorizationException('Nu ai dreptul să publici.');
        }
        $locales = array_values(array_intersect(array_keys(config('podreg.locales')), $locales));
        if ($locales === []) {
            throw ValidationException::withMessages(['locales' => 'Alege cel puțin o limbă.']);
        }
        $errors = [];
        foreach ($locales as $locale) {
            if ($missing = $this->missing($model, $locale)) {
                $errors[] = config("podreg.locales.{$locale}.name").': lipsește '.implode(', ', $missing).'.';
            }
        }
        if ($errors) {
            throw ValidationException::withMessages(['locales' => array_merge(['Nu publicăm traduceri incomplete.'], $errors)]);
        }
        $before = ['status' => $model->status, 'published_locales' => $model->published_locales];
        $model->status = 'published';
        $model->published_locales = $locales;
        if ($model instanceof CatalogItem) {
            $model->updated_by = $user->id;
        }
        $model->save();
        Audit::log('cms.published', $model, $before, ['status' => 'published', 'published_locales' => $locales], $user->id);

        return $model;
    }

    public function unpublish(Model $model, User $user): Model
    {
        if (! $user->allows('cms.publish')) {
            throw new AuthorizationException('Nu ai dreptul să retragi de la publicare.');
        }
        $before = ['status' => $model->status, 'published_locales' => $model->published_locales];
        $model->status = 'draft';
        $model->save();
        Audit::log('cms.unpublished', $model, $before, ['status' => 'draft'], $user->id);

        return $model;
    }

    public function slugTaken(Model $model, string $locale, string $slug): bool
    {
        $q = $model->newQuery()->where("slug->{$locale}", $slug);
        if ($model->exists) {
            $q->whereKeyNot($model->getKey());
        }
        if ($model instanceof CatalogItem) {
            $q->where('category_id', $model->category_id);
        }

        return $q->exists();
    }
}
