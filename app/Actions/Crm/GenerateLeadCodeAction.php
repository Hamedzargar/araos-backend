<?php

namespace App\Actions\Crm;

use App\Models\Lead;

class GenerateLeadCodeAction
{
    /**
     * Generate the lead's one-time code (idempotent).
     */
    public function execute(Lead $lead): Lead
    {
        if ($lead->lead_code) {
            return $lead;
        }

        do {
            $code = (string) random_int(10000, 99999);
        } while (Lead::where('lead_code', $code)->exists());

        $lead->update(['lead_code' => $code]);

        return $lead->fresh();
    }
}
