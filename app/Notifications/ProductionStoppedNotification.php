<?php

namespace App\Notifications;

class ProductionStoppedNotification extends BaseNotification
{
    public function __construct(
        public int $batchId,
        public string $reason,
        public ?string $notes = null,
        public ?int $stoppedBy = null,
    ) {}

    public function toDatabase($notifiable): array
    {
        return [
            'title' => 'توقف خط تولید',
            'body' => "سفارش #{$this->batchId} متوقف شد: {$this->reason}",
            'action_url' => "/production/monitoring?batch_id={$this->batchId}",
            'severity' => 'critical',
            'context' => [
                'production_batch_id' => $this->batchId,
                'reason' => $this->reason,
                'notes' => $this->notes,
                'stopped_by' => $this->stoppedBy,
            ],
        ];
    }
}
