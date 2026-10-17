<?php

namespace App\Actions\Crm;

use App\Enums\LeadStage;
use App\Models\Lead;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SetLeadFinalInfoAction
{
    /**
     * Sales captures the lead's final budget/volume once it has reached sale.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException when the lead is not in a sale stage.
     */
    public function execute(Lead $lead, array $data): Lead
    {
        if (! in_array($lead->stage?->value, LeadStage::saleStages(), true)) {
            throw ValidationException::withMessages([
                'lead' => 'اطلاعات نهایی فقط در مرحله فروش قابل ثبت است.',
            ]);
        }

        return DB::transaction(function () use ($lead, $data) {
            $lead->update(Arr::only($data, ['total_budget', 'purchase_volume']));

            return (new RecalculateLeadAction)->execute($lead->fresh());
        });
    }
}
