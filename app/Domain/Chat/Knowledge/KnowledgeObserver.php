<?php

namespace App\Domain\Chat\Knowledge;

use App\Models\CatalogItem;
use App\Models\Category;
use App\Models\Faq;
use App\Models\ItemOption;
use App\Models\Package;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Ține indexul la zi:
 *  - depublicare / ștergere / approved_for_ai=false ⇒ bucățile dispar în aceeași cerere;
 *  - publicare (sau schimbarea limbilor publicate) ⇒ reindexare sincronă;
 *  - editare de conținut ⇒ marcaj „dirty”, reindexat de jobul scurt din cron (`chat:reindex-dirty`).
 * Erorile de indexare nu blochează niciodată salvarea din panou.
 */
class KnowledgeObserver
{
    private const PUBLISH_FIELDS = ['status', 'published_locales', 'publish_at', 'unpublish_at', 'approved_for_ai', 'deleted_at', 'subject_type', 'subject_id', 'info_campaign_enabled'];

    private static ?bool $ready = null;

    public function __construct(private Indexer $indexer) {}

    public function saved(Model $m): void
    {
        $this->guard(function () use ($m) {
            if ($m instanceof ItemOption) {
                $m->catalog_item_id && $this->indexer->markDirty('item', (int) $m->catalog_item_id);

                return;
            }
            if ($m instanceof Package) {
                CatalogItem::where('package_id', $m->id)->pluck('id')->each(fn ($id) => $this->indexer->markDirty('item', (int) $id));

                return;
            }
            $type = Indexer::typeOf($m);
            if ($type === null) {
                return;
            }
            $public = false;
            foreach (Indexer::locales() as $l) {
                $public = $public || $this->indexer->indexable($type, $m, $l);
            }
            if (! $public || $m->wasRecentlyCreated || $m->wasChanged(self::PUBLISH_FIELDS)) {
                $this->indexer->sync($m); // retragere imediată sau publicare
                $this->related($m, true);
            } else {
                $this->indexer->markDirty($type, (int) $m->getKey());
                $this->related($m, false);
            }
        });
    }

    public function deleted(Model $m): void
    {
        $this->guard(function () use ($m) {
            if ($m instanceof ItemOption) {
                $m->catalog_item_id && $this->indexer->markDirty('item', (int) $m->catalog_item_id);

                return;
            }
            if ($type = Indexer::typeOf($m)) {
                $this->indexer->purge($type, (int) $m->getKey());
                $this->related($m, true);
            }
        });
    }

    public function restored(Model $m): void
    {
        $this->saved($m);
    }

    /** Întrebările legate de un model și fișa SKU urmează starea modelului; modelele urmează categoria (URL). */
    private function related(Model $m, bool $now): void
    {
        if ($m instanceof CatalogItem) {
            Faq::where('subject_type', $m->getMorphClass())->where('subject_id', $m->id)->get()
                ->each(fn (Faq $f) => $now ? $this->indexer->sync($f) : $this->indexer->markDirty('faq', (int) $f->id));
            $sku = Indexer::TYPES['sku'];
            if (class_exists($sku) && Schema::hasTable('skus') && ($s = $sku::where('catalog_item_id', $m->id)->first())) {
                $now ? $this->indexer->sync($s) : $this->indexer->markDirty('sku', (int) $s->id);
            }
        }
        if ($m instanceof Category) {
            CatalogItem::where('category_id', $m->id)->pluck('id')->each(fn ($id) => $this->indexer->markDirty('item', (int) $id));
        }
    }

    private function guard(\Closure $fn): void
    {
        try {
            if (self::$ready ??= Schema::hasTable('knowledge_chunks')) {
                $fn();
            } else {
                self::$ready = null; // migrarea încă nu a rulat (instalare/actualizare)
            }
        } catch (\Throwable $e) {
            Log::warning('chat.index: '.$e->getMessage());
        }
    }

    public static function resetReady(): void
    {
        self::$ready = null;
    }
}
