<?php

namespace App\Support;

use App\Models\Customer;
use App\Models\Note;
use Illuminate\Pagination\LengthAwarePaginator;

class CustomerNotesFeed
{
    public static function paginate(Customer $customer, int $perPage, int $page): LengthAwarePaginator
    {
        $customerNotes = $customer->notes()
            ->with('author')
            ->get()
            ->map(fn ($note) => [
                'sort_at' => $note->created_at,
                'data' => [
                    'id' => $note->id,
                    'key' => 'customer_note:'.$note->id,
                    'body' => $note->body,
                    'side' => $note->side ?? 'crm',
                    'stage' => $note->stage,
                    'lead_id' => null,
                    'lead_code' => null,
                    'author' => $note->author
                        ? trim($note->author->first_name.' '.$note->author->last_name)
                        : null,
                    'created_at' => JalaliDate::toJalaliDateTime($note->created_at),
                    'source' => 'customer_note',
                    'source_label' => 'یادداشت مشتری',
                    // sady: editing/deleting customer notes is disabled for all levels.
                    'editable' => false,
                ],
            ]);

        $leadNotes = Note::query()
            ->where('notable_type', 'App\\Models\\Lead')
            ->whereIn('notable_id', $customer->leads()->select('id'))
            ->with(['author', 'notable'])
            ->get()
            ->map(fn ($note) => [
                'sort_at' => $note->created_at,
                'data' => [
                    'id' => $note->id,
                    'key' => 'lead_note:'.$note->id,
                    'body' => $note->title ? "{$note->title}: {$note->body}" : $note->body,
                    'side' => $note->side,
                    'stage' => $note->stage,
                    'lead_id' => $note->notable?->id,
                    'lead_code' => $note->notable?->lead_code,
                    'author' => $note->author
                        ? trim($note->author->first_name.' '.$note->author->last_name)
                        : null,
                    'created_at' => JalaliDate::toJalaliDateTime($note->created_at),
                    'source' => 'lead_note',
                    'source_label' => 'یادداشت لید',
                    'editable' => false,
                ],
            ]);

        $merged = $customerNotes->concat($leadNotes)->sortByDesc('sort_at')->values();
        $items = $merged->forPage($page, $perPage)->pluck('data')->values()->all();

        return new LengthAwarePaginator($items, $merged->count(), $perPage, $page, [
            'path' => LengthAwarePaginator::resolveCurrentPath(),
            'query' => request()->query(),
        ]);
    }
}
