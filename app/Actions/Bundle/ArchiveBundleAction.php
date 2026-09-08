<?php

namespace App\Actions\Bundle;

use App\Models\Bundle;

class ArchiveBundleAction
{
    public function execute(Bundle $bundle, bool $archive): Bundle
    {
        $bundle->update([
            'is_active' => ! $archive,
            'is_archived' => $archive,
        ]);

        return $bundle->fresh();
    }
}