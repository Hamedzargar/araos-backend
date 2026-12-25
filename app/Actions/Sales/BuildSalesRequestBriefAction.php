<?php

namespace App\Actions\Sales;

use App\Models\Lead;
use App\Support\JalaliDate;
use App\Support\LeadOptions;

class BuildSalesRequestBriefAction
{
    /**
     * Short brief shown before a negotiator accepts a random sales lead.
     *
     * @return array{type: string, type_label: string|null, date: string|null, time: string|null, address: string|null, text: string}
     */
    public function execute(Lead $lead): array
    {
        $lead->loadMissing(['customer.addresses', 'showroomSlot', 'salesMeetings']);

        $meeting = $lead->salesMeetings
            ->sortByDesc('id')
            ->first(fn ($meeting) => $meeting->status?->value === 'scheduled')
            ?? $lead->salesMeetings->sortByDesc('id')->first();

        $type = $lead->connection_type ?? $meeting?->route ?? 'customer_site';
        $date = $meeting?->date;
        $time = $meeting?->time;

        if ($type === 'showroom') {
            $date = $date ?? $lead->showroomSlot?->date;
            $time = $time ?? $lead->showroomSlot?->start_time;
        } elseif ($type === 'customer_site') {
            $date = $date ?? JalaliDate::toJalaliDate($lead->customer_site_suggested_date);
            $time = $time ?? $lead->customer_site_suggested_time;
        }

        $address = $type === 'customer_site' ? $this->address($lead) : null;

        return [
            'type' => $type,
            'type_label' => LeadOptions::label('connection_type', $type),
            'date' => $date,
            'time' => $time,
            'address' => $address,
            'text' => $this->text($type, $date, $time, $address),
        ];
    }

    protected function address(Lead $lead): ?string
    {
        if (filled($lead->customer_site_address)) {
            return $lead->customer_site_address;
        }

        $address = $lead->customer?->addresses?->firstWhere('is_default', true)
            ?? $lead->customer?->addresses?->first();

        return $address?->address_detail;
    }

    protected function text(string $type, ?string $date, ?string $time, ?string $address): string
    {
        if ($type === 'fast_track') {
            return 'این یک مشتری فست‌ترک است.';
        }

        $when = trim(
            ($date !== null ? "در تاریخ {$date}" : '')
            .($time !== null ? " ساعت {$time}" : '')
        );

        if ($type === 'showroom') {
            return $when !== ''
                ? "این یک جلسه شوروم {$when} است."
                : 'این یک جلسه شوروم است.';
        }

        if ($type === 'customer_site') {
            $text = 'این یک بازدید از محل مشتری';

            if ($when !== '') {
                $text .= " {$when}";
            }

            if (filled($address)) {
                $text .= " به آدرس {$address}";
            }

            return $text.' است.';
        }

        return 'این یک جلسه فروش است.';
    }
}
