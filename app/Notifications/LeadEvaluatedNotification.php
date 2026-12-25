<?php

namespace App\Notifications;

use App\Models\Admin;
use App\Models\Lead;
use App\Support\JalaliDate;
use Carbon\Carbon;
use Illuminate\Notifications\AnonymousNotifiable;

class LeadEvaluatedNotification extends BaseNotification
{
    public function __construct(
        public readonly Lead $lead,
        public readonly string $result,
        public readonly ?Admin $evaluator = null,
        public readonly ?Carbon $evaluatedAt = null,
        public readonly ?string $reason = null,
        public readonly ?string $description = null,
        public readonly ?string $poolLabel = null,
    ) {}

    public function toDatabase(Admin|AnonymousNotifiable $notifiable): array
    {
        $evaluator = $this->evaluator
            ? trim($this->evaluator->first_name.' '.$this->evaluator->last_name)
            : 'سیستم';
        $date = JalaliDate::toJalaliDateTimeValue($this->evaluatedAt ?? now());

        if ($this->result === 'accepted') {
            $title = 'لید پذیرفته شد';
            $body = "لید توسط {$evaluator} در {$date} پذیرفته شد و به شما تخصیص یافت.";
            $severity = 'info';
        } else {
            $title = 'لید رد شد';
            $parts = ["لید توسط {$evaluator} در {$date} رد شد."];

            if ($this->reason) {
                $parts[] = "دلیل: {$this->reason}.";
            }

            if ($this->description) {
                $parts[] = "توضیحات: {$this->description}.";
            }

            if ($this->poolLabel) {
                $parts[] = "منتقل شد به {$this->poolLabel}.";
            }

            $body = implode(' ', $parts);
            $severity = 'warning';
        }

        return [
            'title' => $title,
            'body' => $body,
            'action_url' => "/leads/{$this->lead->id}",
            'severity' => $severity,
            'context' => [
                'lead_id' => $this->lead->id,
                'result' => $this->result,
                'evaluator_id' => $this->evaluator?->id,
                'reason' => $this->reason,
                'description' => $this->description,
                'pool' => $this->poolLabel,
            ],
        ];
    }
}
