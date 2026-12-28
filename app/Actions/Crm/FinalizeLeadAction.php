<?php

namespace App\Actions\Crm;

use App\Enums\SalesMeetingStatus;
use App\Models\Lead;
use App\Support\NotificationCatalog;
use App\Support\Notifier;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class FinalizeLeadAction
{
    /**
     * Finalize a sale: record the visit, close the scheduled meeting and save
     * the Funnel 3 state. The pre-invoice code is issued only by a Funnel 3
     * advance that carries purchase_volume + total_budget.
     */
    public function execute(Lead $lead): Lead
    {
        $this->guard($lead);

        return DB::transaction(function () use ($lead) {
            $this->advanceMeeting($lead);

            $result = (new AdvanceLeadFunnelAction)->execute($lead->fresh());

            $actor = Notifier::actor();

            Notifier::toAdmins(
                Notifier::withPermission('sales.leads.super-negotiator'),
                NotificationCatalog::leadFinalized($result, $actor),
                $actor,
            );

            return $result;
        });
    }

    protected function guard(Lead $lead): void
    {
        if (! $lead->isInSaleStage()) {
            throw ValidationException::withMessages([
                'lead' => 'نهایی‌سازی فقط در مرحله فروش امکان‌پذیر است.',
            ]);
        }

        if ($lead->total_budget === null || $lead->purchase_volume === null) {
            throw ValidationException::withMessages([
                'total_budget' => 'بودجه کل و حجم خرید باید ثبت شده باشد.',
            ]);
        }

        if ($lead->items()->doesntExist()) {
            throw ValidationException::withMessages([
                'requested_products' => 'حداقل یک کالا باید انتخاب شده باشد.',
            ]);
        }
    }

    protected function advanceMeeting(Lead $lead): void
    {
        $meeting = $lead->salesMeetings()
            ->where('status', SalesMeetingStatus::Scheduled->value)
            ->latest('id')
            ->first();

        if ($meeting) {
            (new AdvanceSalesMeetingStatusAction)->execute($meeting);
        }
    }
}
