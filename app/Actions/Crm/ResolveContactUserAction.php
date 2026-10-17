<?php

namespace App\Actions\Crm;

use App\Models\User;
use Illuminate\Support\Str;

class ResolveContactUserAction
{
    /**
     * Resolve a contact person to a User, matched by phone (created if missing).
     */
    public function execute(string $phone, ?string $fullName = null, ?string $email = null): User
    {
        $phone = trim($phone);

        $user = User::where('phone_number', $phone)->first();

        if ($user) {
            if ($fullName !== null && trim($fullName) !== '') {
                [$first, $last] = $this->splitName($fullName);
                $user->update(['first_name' => $first, 'last_name' => $last]);
            }

            return $user;
        }

        [$first, $last] = $this->splitName($fullName !== null && trim($fullName) !== '' ? $fullName : $phone);

        $email = $email !== null && $email !== '' && ! User::where('email', $email)->exists()
            ? $email
            : null;

        return User::create([
            'first_name' => $first,
            'last_name' => $last,
            'phone_number' => $phone,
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
