<?php

namespace App\Http\Resources;

use App\Enums\SalesMeetingStatus;
use App\Models\Admin;
use App\Support\JalaliDate;
use App\Support\LeadOptions;
use App\Support\SaleAccess;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SalesMeetingResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'lead_id' => $this->lead_id,
            'lead' => $this->whenLoaded('lead', function () {
                if (! $this->lead) {
                    return null;
                }

                $assignment = $this->lead->slaAssignment();

                return [
                    'id' => $this->lead->id,
                    'full_name' => $this->lead->contactName(),
                    'organization_name' => $this->lead->customer?->legal_name,
                    'lead_code' => $this->lead->lead_code,
                    'stage' => $this->lead->stage?->value,
                    'stage_label' => $this->lead->stage?->label(),
                    // sady: وضعیت مغایرت برای قفل اقدامات در کارتابل فروش
                    'information_discrepancy' => (bool) $this->lead->information_discrepancy,
                    'information_discrepancy_status' => $this->lead->information_discrepancy_status,
                    'has_unresolved_discrepancy' => $this->lead->hasUnresolvedDiscrepancy(),
                    // sady: SLA فقط از تخصیص فعال (و در cold_pool منقضی‌شده)
                    'sla_deadline' => $assignment?->deadline?->toIso8601String(),
                    'sla_released_reason' => $assignment?->released_reason,
                    'sla_minutes' => $assignment?->sla_minutes,
                    'sla_expired' => $this->lead->sla_expired_at !== null || $assignment?->released_reason === 'sla',
                ];
            }),
            'expert' => $this->whenLoaded('expert', fn () => $this->expert ? [
                'id' => $this->expert->id,
                'full_name' => trim($this->expert->first_name.' '.$this->expert->last_name),
            ] : null),
            'can_take' => $this->canTake($request),
            'can_assign' => $this->canAssign($request),
            'can_manage' => $this->canManage($request),
            'route' => $this->route,
            'route_label' => LeadOptions::label('connection_type', $this->route),
            'date' => $this->resolvedDate(),
            'time' => $this->resolvedTime(),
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
                'lead_id' => $this->lead_id,
                'lead_code' => $this->lead?->lead_code,
                'author' => $note->relationLoaded('author') && $note->author
                    ? trim($note->author->first_name.' '.$note->author->last_name)
                    : null,
                'created_at' => JalaliDate::toJalaliDateTime($note->created_at),
            ])),
        ];
    }

    protected function actor(Request $request): ?Admin
    {
        $user = $request->user();

        return $user instanceof Admin ? $user : null;
    }

    protected function canTake(Request $request): bool
    {
        $actor = $this->actor($request);

        return $actor !== null && SaleAccess::canTakeMeeting($actor, $this->resource);
    }

    protected function canAssign(Request $request): bool
    {
        $actor = $this->actor($request);

        return $actor !== null && SaleAccess::canAssignMeeting($actor, $this->resource);
    }

    protected function canManage(Request $request): bool
    {
        $actor = $this->actor($request);

        return $actor !== null && SaleAccess::canManageMeeting($actor, $this->resource);
    }

    /**
     * A label to render instead of the date/time when there is no schedule.
     */
    protected function scheduleLabel(): ?string
    {
        if ($this->route === 'fast_track') {
            return 'فست‌ترک';
        }

        if ($this->resolvedDate() === null && $this->resolvedTime() === null) {
            return 'بدون زمان‌بندی';
        }

        return null;
    }

    /** sady: تاریخ جلسه؛ در نبود تاریخ روی جلسه، از شوروم/محل مشتری لید خوانده می‌شود */
    protected function resolvedDate(): ?string
    {
        if ($this->date !== null) {
            return $this->date;
        }

        $lead = $this->relationLoaded('lead') ? $this->lead : null;

        if (! $lead) {
            return null;
        }

        if ($this->route === 'showroom') {
            return $lead->showroomSlot?->date;
        }

        if ($this->route === 'customer_site') {
            return $lead->customer_site_suggested_date;
        }

        return null;
    }

    /** sady: ساعت جلسه؛ در نبود ساعت روی جلسه، از شوروم/محل مشتری لید خوانده می‌شود */
    protected function resolvedTime(): ?string
    {
        if ($this->time !== null) {
            return $this->time;
        }

        $lead = $this->relationLoaded('lead') ? $this->lead : null;

        if (! $lead) {
            return null;
        }

        if ($this->route === 'showroom') {
            return $lead->showroomSlot?->start_time;
        }

        if ($this->route === 'customer_site') {
            return $lead->customer_site_suggested_time;
        }

        return null;
    }

    /**
     * Fast-track meetings are never "scheduled"; use a pending label instead.
     */
    protected function statusLabel(): ?string
    {
        if ($this->route === 'fast_track'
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
