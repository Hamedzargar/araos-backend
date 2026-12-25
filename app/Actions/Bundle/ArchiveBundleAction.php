<?php

namespace App\Actions\Bundle;

use App\Models\Bundle;

class ArchiveBundleAction
{
    public function execute(Bundle $bundle, bool $archive = true): Bundle
    {
        $bundle->update([
            'is_archived' => $archive,
        ]);

        return $bundle->fresh();
    }
}
