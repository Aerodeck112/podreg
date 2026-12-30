<?php

namespace App\Models\Concerns;

/**
 * JSON-per-locale translatable fields. Declare `protected array $translatable = [...]`
 * and cast those attributes to 'array'.
 */
trait HasTranslations
{
    /** Translation of a field; falls back to default locale only when $fallback is true. */
    public function t(string $field, ?string $locale = null, bool $fallback = true): mixed
    {
        $locale ??= app()->getLocale();
        $data = $this->getAttribute($field);
        if (! is_array($data)) {
            return $data;
        }
        $val = $data[$locale] ?? null;
        if (($val === null || $val === '' || $val === []) && $fallback) {
            $val = $data[config('podreg.default_locale', 'ro')] ?? null;
        }

        return $val;
    }

    public function setT(string $field, string $locale, mixed $value): static
    {
        $data = $this->getAttribute($field) ?? [];
        $data[$locale] = $value;
        $this->setAttribute($field, $data);

        return $this;
    }

    /** Is this entity publicly visible in the given locale? (never publish incomplete translations) */
    public function isPublishedIn(?string $locale = null): bool
    {
        $locale ??= app()->getLocale();
        if (($this->status ?? null) !== 'published') {
            return false;
        }
        if (isset($this->publish_at) && $this->publish_at && $this->publish_at->isFuture()) {
            return false;
        }
        if (isset($this->unpublish_at) && $this->unpublish_at && $this->unpublish_at->isPast()) {
            return false;
        }

        return in_array($locale, $this->published_locales ?? [], true);
    }

    public function scopePublishedIn($query, ?string $locale = null)
    {
        $locale ??= app()->getLocale();
        $query->where($this->getTable().'.status', 'published')->whereJsonContains($this->getTable().'.published_locales', $locale);
        if (in_array('publish_at', $this->getFillable(), true) || $this->getTable() === 'catalog_items' || $this->getTable() === 'pages') {
            $query->where(fn ($q) => $q->whereNull($this->getTable().'.publish_at')->orWhere($this->getTable().'.publish_at', '<=', now()));
        }

        return $query;
    }
}
