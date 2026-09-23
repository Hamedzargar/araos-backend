<?php

namespace App\Actions\Media;

use Illuminate\Database\Eloquent\Model;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

class AttachMediaAction
{
    /**
     * Attach already-uploaded media records (by id) to a model under a
     * collection. Any media previously attached to the model in that
     * collection is detached first (replace semantics).
     *
     * @param  array<int, int>  $mediaIds
     */
    public function execute(Model $model, string $collection, array $mediaIds): void
    {
        $mediaIds = array_values(array_unique(array_filter(array_map('intval', $mediaIds))));

        // Replace semantics: detach existing media in this collection that are
        // NOT part of the new list. Media being re-attached must be preserved,
        // otherwise an update that keeps the same featured/gallery image would
        // delete the media row before it can be re-attached.
        Media::where('model_type', $model->getMorphClass())
            ->where('model_id', $model->getKey())
            ->where('collection_name', $collection)
            ->when(! empty($mediaIds), fn ($q) => $q->whereNotIn('id', $mediaIds))
            ->delete();

        if (! empty($mediaIds)) {
            Media::whereIn('id', $mediaIds)
                ->update([
                    'model_type' => $model->getMorphClass(),
                    'model_id' => $model->getKey(),
                    'collection_name' => $collection,
                ]);
        }

        // Clear the cached media relation so subsequent reads are correct.
        $model->unsetRelation('media');
    }
}
