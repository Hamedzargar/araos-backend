<?php

namespace App\Actions\Crm;

use App\Models\User;
use Illuminate\Support\Str;

class ResolveContactUserAction
{
    /**
     * Resolve a contact person to a User, matched by phone (created if missing).
     * A contact without a phone is created with a NULL phone_number.
     */
    public function execute(?string $phone, ?string $fullName = null, ?string $email = null): User
    {
        $phone = $phone !== null ? trim($phone) : '';

        if ($phone !== '') {
            $user = User::where('phone_number', $phone)->first();

            if ($user) {
                if ($fullName !== null && trim($fullName) !== '') {
                    [$first, $last] = $this->splitName($fullName);
                    $user->update(['first_name' => $first, 'last_name' => $last]);
                }

                return $user;
            }
        }

        $name = $fullName !== null && trim($fullName) !== ''
            ? $fullName
            : ($phone !== '' ? $phone : 'مخاطب');

        [$first, $last] = $this->splitName($name);

        $email = $email !== null && $email !== '' && ! User::where('email', $email)->exists()
            ? $email
            : null;

        return User::create([
            'first_name' => $first,
            'last_name' => $last,
            'phone_number' => $phone !== '' ? $phone : null,
            'email' => $email ?: 'user-'.Str::uuid().'@crm.local',
            'password' => bcrypt(Str::random(16)),
        ]);
    }

    /**
     * @return array{0: string, 1: string}
     */
    protected function splitName(string $name): array
    {
        $parts = preg_split('/\s+/', trim($name), 2) ?: [];

        return [$parts[0] ?? $name, $parts[1] ?? ''];
    }
}
