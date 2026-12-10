<?php

namespace App\Http\Resources;

use App\Enums\PreferredInteractionType;
use App\Enums\SalesMeetingStatus;
use App\Support\JalaliDate;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SalesMeetingResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'lead_id' => $this->lead_id,
            'lead' => $this->whenLoaded('lead', fn () => $this->lead ? [
                'id' => $this->lead->id,
                'full_name' => $this->lead->contactName(),
                'organization_name' => $this->lead->customer?->legal_name,
                'lead_code' => $this->lead->lead_code,
                'stage' => $this->lead->stage?->value,
                'stage_label' => $this->lead->stage?->label(),
            ] : null),
            'expert' => $this->whenLoaded('expert', fn () => $this->expert ? [
                'id' => $this->expert->id,
                'full_name' => trim($this->expert->first_name.' '.$this->expert->last_name),
            ] : null),
            'route' => $this->route?->value,
            'date' => $this->date,
            'time' => $this->time,
            'schedule_label' => $this->scheduleLabel(),
            'status' => $this->status?->value,
            'status_label' => $this->statusLabel(),
            'completion_percent' => $this->completionPercent(),
            'result' => $this->result,
            'no_show_reason' => $this->no_show_reason,
            'notes' => $this->whenLoaded('notes', fn () => $this->notes->map(fn ($note) => [
                'id' => $note->id,
                'title' => $note->title,
                'body' => $note->body,
                'side' => $note->side,
                'stage' => $note->stage,
                'lead_code' => $this->lead?->lead_code,
                'author' => $note->relationLoaded('author') && $note->author
                    ? trim($note->author->first_name.' '.$note->author->last_name)
                    : null,
                'created_at' => JalaliDate::toJalaliDateTime($note->created_at),
            ])),
        ];
    }

    /**
     * A label to render instead of the date/time when there is no schedule.
     */
    protected function scheduleLabel(): ?string
    {
        if ($this->route?->value === PreferredInteractionType::FastTrack->value) {
            return 'فست‌ترک';
        }

        if ($this->date === null && $this->time === null) {
            return 'بدون زمان‌بندی';
        }

        return null;
    }

    /**
     * Fast-track meetings are never "scheduled"; use a pending label instead.
     */
    protected function statusLabel(): ?string
    {
        if ($this->route?->value === PreferredInteractionType::FastTrack->value
            && $this->status === SalesMeetingStatus::Scheduled) {
            return 'در انتظار انجام';
        }

        return $this->status?->label();
    }

    /**
     * Synced with the lead's stage completion (100% only at `invoiced`).
     */
    protected function completionPercent(): int
    {
        $lead = $this->lead;

        if (! $lead || ! $lead->stage) {
            return (int) $this->completion_percent;
        }

        return $lead->stage->completionPercent();
    }
}
