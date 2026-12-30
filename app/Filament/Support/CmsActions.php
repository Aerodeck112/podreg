<?php

namespace App\Filament\Support;

use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Illuminate\Database\Eloquent\Model;

/** Modal create/edit/delete actions for the simple CMS resources, wired to CmsFormData (sanitize + translator guard). */
final class CmsActions
{
    /** @param class-string<Model> $model */
    public static function create(string $model, string $label, array $options = [], ?\Closure $mutate = null): CreateAction
    {
        return CreateAction::make()->label($label)->icon('heroicon-o-plus')->modalHeading($label)
            ->visible(fn () => Cms::canEdit())
            ->createAnother(false)
            ->mutateDataUsing(function (array $data) use ($model, $options, $mutate) {
                abort_unless(Cms::canEdit(), 403);
                $data = CmsFormData::prepare($model, $data, null, $options);

                return $mutate ? $mutate($data, null) : $data;
            });
    }

    /** @param class-string<Model> $model */
    public static function edit(string $model, array $options = [], ?\Closure $mutate = null, bool $translatable = true): EditAction
    {
        return EditAction::make()->label(fn () => Cms::canEdit() ? 'Editează' : 'Traduce')
            ->visible(fn () => Cms::canEdit() || ($translatable && Cms::canTranslate()))
            ->mutateRecordDataUsing(fn (array $data) => CmsFormData::forForm($data, $options))
            ->mutateDataUsing(function (array $data, Model $record) use ($model, $options, $mutate) {
                $data = CmsFormData::prepare($model, $data, $record, $options);

                return ($mutate && Cms::canEdit()) ? $mutate($data, $record) : $data;
            });
    }

    public static function delete(string $heading = 'Ștergi definitiv?'): DeleteAction
    {
        return DeleteAction::make()->label('Șterge')->modalHeading($heading)
            ->visible(fn () => Cms::canEdit() && Cms::canDelete());
    }
}
