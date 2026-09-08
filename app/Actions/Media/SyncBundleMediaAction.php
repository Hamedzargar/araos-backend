<?php

namespace App\Actions\Media;

use App\Models\Bundle;

class SyncBundleMediaAction
{
    /**
     * Attach bundle media by uploaded media ids.
     *
     * @param  array<string, mixed>  $data
     */
    public function execute(Bundle $bundle, array $data): void
    {
        $attacher = new AttachMediaAction;

        if (isset($data['featured_media_id'])) {
            $attacher->execute($bundle, 'featured_image', [$data['featured_media_id']]);
        }

        if (isset($data['gallery_media_ids'])) {
            $attacher->execute($bundle, 'gallery', $data['gallery_media_ids']);
        }

        if (isset($data['brief_gallery_media_ids'])) {
            $attacher->execute($bundle, 'brief_gallery', $data['brief_gallery_media_ids']);
        }
    }
}
