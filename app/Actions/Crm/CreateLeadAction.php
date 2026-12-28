<?php

namespace App\Actions\Crm;

use App\Models\Lead;

/**
 * Create a marketing lead. Every lead starts at `lead` and goes through the
 * unified evaluation queue; existing customers are linked during evaluation.
 */
class CreateLeadAction
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function execute(array $data): Lead
    {
        return (new SaveLeadAction)->execute($data);
    }
}
