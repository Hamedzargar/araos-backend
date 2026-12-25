<?php

namespace App\Notifications;

use App\Models\Admin;
use App\Models\SalesMeeting;
use App\Support\LeadOptions;
use Illuminate\Notifications\AnonymousNotifiable;

class SalesMeetingCreatedNotification extends BaseNotification
{
    public function __construct(
        public readonly SalesMeeting $meeting,
        public readonly ?Admin $actor = null,
    ) {}

    public function toDatabase(Admin|AnonymousNotifiable $notifiable): array
    {
        $lead = $this->meeting->lead;
        $customer = $lead?->customer?->trade_name ?? $lead?->customer?->legal_name;
        $label = $customer ? "«{$customer}»" : ($lead ? "لید #{$lead->id}" : 'لید');

        $routeLabel = LeadOptions::label('connection_type', $this->meeting->route) ?? $this->meeting->route;
        $schedule = ($this->meeting->date || $this->meeting->time)
            ? ' در تاریخ '.($this->meeting->date ?? '-').' ساعت '.($this->meeting->time ?? '-')
            : '';

        return [
            'title' => 'جلسه فروش جدید',
            'body' => "جلسه جدید ({$routeLabel}) برای لید {$label}{$schedule} تنظیم شد.",
            'action_url' => '/sales-meetings',
            'severity' => 'info',
            'context' => [
                'meeting_id' => $this->meeting->id,
                'lead_id' => $this->meeting->lead_id,
                'route' => $this->meeting->route,
                'date' => $this->meeting->date,
                'time' => $this->meeting->time,
                'expert_id' => $this->meeting->expert_id,
                'actor_id' => $this->actor?->getKey(),
            ],
        ];
    }
}
