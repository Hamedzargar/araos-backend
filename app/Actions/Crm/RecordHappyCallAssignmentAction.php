<?php

namespace App\Actions\Crm;

use App\Models\Admin;
use App\Models\HappyCall;
use App\Support\CrmAccess;
use App\Support\NotificationCatalog;
use App\Support\Notifier;

class RecordHappyCallAssignmentAction
{
    public function assigned(
        HappyCall $happyCall,
        Admin $specialist,
        ?Admin $actor = null,
        bool $automatic = false,
    ): void {
        $happyCall->loadMissing(['invoice.lead', 'customer']);
        $invoice = $happyCall->invoice;
        $lead = $invoice?->lead;
        $code = (string) $happyCall->invoice_id;
        $customerName = $happyCall->customer?->trade_name
            ?? $happyCall->customer?->legal_name
            ?? "مشتری #{$happyCall->customer_id}";
        $specialistName = $this->name($specialist);

        if ($lead) {
            $body = $automatic
                ? "سفارش هپی‌کال «{$code}» مشتری «{$customerName}» به‌صورت خودکار به کارشناس CRM ({$specialistName}) تخصیص یافت."
                : "سفارش هپی‌کال «{$code}» مشتری «{$customerName}» توسط {$this->name($actor)} به کارشناس CRM ({$specialistName}) تخصیص یافت.";

            $lead->notes()->create([
                'body' => $body,
                'context' => 'happy_call',
                'side' => 'crm',
                'stage' => 'happy_call',
                'noted_by' => $actor?->id,
            ]);
        }

        Notifier::toAdmin(
            $specialist,
            NotificationCatalog::happyCallAssigned($happyCall, $specialist, $actor),
            $actor,
        );
    }

    public function unassigned(HappyCall $happyCall, ?Admin $actor = null): void
    {
        $happyCall->loadMissing(['invoice', 'customer']);

        Notifier::toAdmins(
            Notifier::withPermission(CrmAccess::HAPPY_CALLS_MANAGE),
            NotificationCatalog::happyCallUnassigned($happyCall, $actor),
            $actor,
        );
    }

    protected function name(?Admin $admin): string
    {
        if (! $admin) {
            return 'سیستم';
        }

        $name = trim($admin->first_name.' '.$admin->last_name);

        return $name !== '' ? $name : 'سیستم';
    }
}
