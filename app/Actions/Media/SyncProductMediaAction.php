<?php

namespace App\Actions\Media;

use App\Models\Product;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

class SyncProductMediaAction
{
    /**
     * Attach product media by uploaded media ids.
     *
     * @param  array<string, mixed>  $data
     */
    public function execute(Product $product, array $data): void
    {
        $attacher = new AttachMediaAction;

        if (isset($data['featured_media_id'])) {
            $attacher->execute($product, 'featured_image', [$data['featured_media_id']]);
        }

        if (isset($data['gallery_media_ids'])) {
            $attacher->execute($product, 'gallery', $data['gallery_media_ids']);
        }

        if (isset($data['product_files'])) {
            $this->syncProductFiles($product, $data['product_files']);
        }
    }

    /**
     * Product files carry title + reupload_on_replacement in custom_properties.
     *
     * @param  array<int, array{media_id:int, title?:string|null, reupload_on_replacement?:bool}>  $files
     */
    protected function syncProductFiles(Product $product, array $files): void
    {
        $mediaIds = array_values(array_unique(array_filter(array_map('intval', array_column($files, 'media_id')))));

        // Replace semantics: delete only product-file media NOT in the new list.
        // Media being re-attached must be preserved, otherwise an update that
        // keeps existing files would delete their media rows before re-attaching.
        Media::where('model_type', $product->getMorphClass())
            ->where('model_id', $product->getKey())
            ->where('collection_name', 'product-files')
            ->when(! empty($mediaIds), fn ($q) => $q->whereNotIn('id', $mediaIds))
            ->delete();

        foreach ($files as $file) {
            Media::whereKey($file['media_id'])->update([
                'model_type' => $product->getMorphClass(),
                'model_id' => $product->getKey(),
                'collection_name' => 'product-files',
                'custom_properties' => [
                    'title' => $file['title'] ?? null,
                    'reupload_on_replacement' => (bool) ($file['reupload_on_replacement'] ?? false),
                ],
            ]);
        }

        $product->unsetRelation('media');
    }
}
