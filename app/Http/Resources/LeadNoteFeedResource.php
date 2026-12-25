<?php

namespace App\Http\Resources;

use App\Models\Lead;
use App\Models\SalesMeeting;
use App\Support\JalaliDate;
use App\Support\LeadOptions;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class LeadNoteFeedResource extends JsonResource
{
    public function __construct($resource, protected Lead $lead)
    {
        parent::__construct($resource);
    }

    public function toArray(Request $request): array
    {
        $meeting = $this->notable instanceof SalesMeeting ? $this->notable : null;

        return [
            'id' => $this->id,
            'body' => $this->body,
            'title' => $this->title,
            'side' => $this->side,
            'stage' => $this->stage,
            'lead_id' => $this->lead->id,
            'lead_code' => $this->lead->lead_code,
            'author' => $this->author ? [
                'id' => $this->author->id,
                'full_name' => trim($this->author->first_name.' '.$this->author->last_name),
            ] : null,
            'created_at' => JalaliDate::toJalaliDateTime($this->created_at),
            'source' => $meeting ? 'meeting' : 'lead',
            'meeting' => $meeting ? [
                'id' => $meeting->id,
                'route' => $meeting->route,
                'route_label' => LeadOptions::label('connection_type', $meeting->route),
                'date' => $meeting->date,
                'time' => $meeting->time,
            ] : null,
        ];
    }
}
