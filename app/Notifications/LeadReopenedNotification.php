<?php

namespace App\Notifications;

use App\Enums\SalesMeetingStatus;
use App\Models\Admin;
use App\Models\Lead;
use App\Models\SalesMeeting;
use Illuminate\Notifications\AnonymousNotifiable;

class LeadReopenedNotification extends BaseNotification
{
    public function __construct(
        public readonly Lead $lead,
        public readonly SalesMeeting $meeting,
        public readonly SalesMeetingStatus $status,
        public readonly ?string $reason = null,
        public readonly ?string $notes = null,
    ) {}

    public function toDatabase(Admin|AnonymousNotifiable $notifiable): array
    {
        $customer = $this->lead->customer?->trade_name ?? $this->lead->customer?->legal_name;
        $label = $customer ? "«{$customer}»" : "لید #{$this->lead->id}";

        $body = "جلسه لید {$label} با وضعیت «{$this->status->label()}» ثبت شد و لید برای تنظیم جلسه جدید به شما بازگشت.";

        if ($this->reason) {
            $body .= " دلیل: {$this->reason}.";
        }

        return [
            'title' => 'لید برای جلسه جدید بازگشایی شد',
            'body' => $body,
            'action_url' => "/leads/{$this->lead->id}",
            'severity' => 'warning',
            'context' => [
                'lead_id' => $this->lead->id,
                'meeting_id' => $this->meeting->id,
                'status' => $this->status->value,
                'reason' => $this->reason,
                'notes' => $this->notes,
            ],
        ];
    }
}
