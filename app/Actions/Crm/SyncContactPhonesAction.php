<?php

namespace App\Actions\Crm;

use App\Models\CustomerUser;

class SyncContactPhonesAction
{
    /**
     * Upsert the primary (default) phone and replace any additional phones.
     *
     * @param  array<string, mixed>  $data
     */
    public function execute(CustomerUser $relation, array $data): void
    {
        $phone = trim((string) ($data['phone'] ?? ''));
        $hasPrimaryPayload = $phone !== ''
            || array_key_exists('phone_type', $data)
            || array_key_exists('phone_extension', $data);

        if ($hasPrimaryPayload) {
            $default = $relation->phones()->where('is_default', true)->first()
                ?? $relation->phones()->first();

            $type = (string) ($data['phone_type'] ?? $default?->type ?? 'phone');
            $extension = $type === 'fixed'
                ? ($data['phone_extension'] ?? $default?->extension)
                : null;

            if ($default) {
                $default->update([
                    'type' => $type,
                    'number' => $phone !== '' ? $phone : $default->number,
                    'extension' => $extension,
                    'is_default' => true,
                ]);
            } elseif ($phone !== '') {
                $relation->phones()->create([
                    'type' => $type,
                    'number' => $phone,
                    'extension' => $extension,
                    'is_default' => true,
                ]);
            }
        }

        if (array_key_exists('phones', $data)) {
            $relation->phones()->where('is_default', false)->delete();

            foreach ((array) ($data['phones'] ?? []) as $row) {
                $type = (string) ($row['type'] ?? 'phone');

                $relation->phones()->create([
                    'type' => $type,
                    'number' => (string) ($row['number'] ?? ''),
                    'extension' => $type === 'fixed' ? ($row['extension'] ?? null) : null,
                    'is_default' => false,
                ]);
            }
        }
    }
}
