<?php

namespace App\Notifications;

class ProductionHaltedNotification extends BaseNotification
{
    public function __construct(
        public int $stopId,
        public string $reason,
        public ?string $notes = null,
        public int $affectedBatches = 0,
        public ?int $stoppedBy = null,
    ) {}

    public function toDatabase($notifiable): array
    {
        return [
            'title' => 'توقف تولید',
            'body' => "تولید متوقف شد: {$this->reason}",
            'action_url' => '/production/monitoring',
            'severity' => 'critical',
            'context' => [
                'production_stop_id' => $this->stopId,
                'reason' => $this->reason,
                'notes' => $this->notes,
                'affected_batches' => $this->affectedBatches,
                'stopped_by' => $this->stoppedBy,
            ],
        ];
    }
}
