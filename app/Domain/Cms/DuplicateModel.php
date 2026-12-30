<?php

namespace App\Domain\Cms;

use App\Models\CatalogItem;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * "Duplică model": a draft copy with the same content, photos and options.
 * NEVER copied: SKU, stock, publication, price approvals (prices arrive as drafts, not public).
 */
final class DuplicateModel
{
    public function __construct(private readonly RevisionService $revisions) {}

    public function handle(CatalogItem $source, User $user, ?string $titleSuffix = ' (copie)'): CatalogItem
    {
        return DB::transaction(function () use ($source, $user, $titleSuffix) {
            $source->load(['media', 'options.prices', 'prices']);
            $copy = $source->duplicateAsDraft($user->id);
            $title = $copy->title ?? [];
            foreach ($title as $locale => $value) {
                if (filled($value)) {
                    $title[$locale] = $value.$titleSuffix;
                }
            }
            $copy->title = $title;
            $copy->configurator_enabled = false;
            $copy->updated_by = $user->id;
            $copy->save();
            // only the price in force is useful as a starting draft; history stays with the original
            $keep = $copy->prices()->orderByDesc('id')->get()->unique('kind')->pluck('id');
            $copy->prices()->whereNotIn('id', $keep)->delete();
            $this->revisions->record($copy, 'manual', 'Duplicat din „'.$source->t('title').'”', $user->id);
            Audit::log('cms.item.duplicated', $copy, null, ['source_id' => $source->id], $user->id);

            return $copy;
        });
    }
}
