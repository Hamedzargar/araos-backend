<?php

namespace App\Support;

/**
 * Company bank accounts (config-driven, extendable). The payment stores the
 * account `id`; `label()` resolves the display string.
 */
class BankAccount
{
    /**
     * @return array<int, array{id: string, bank: string, title: string, number: string, label: string}>
     */
    public static function all(): array
    {
        return array_map(fn (array $account) => [
            ...$account,
            'label' => self::labelFor($account),
        ], config('bank_accounts.accounts', []));
    }

    /**
     * @return array<int, string>
     */
    public static function ids(): array
    {
        return array_column(config('bank_accounts.accounts', []), 'id');
    }

    public static function label(?string $id): ?string
    {
        if ($id === null) {
            return null;
        }

        foreach (config('bank_accounts.accounts', []) as $account) {
            if (($account['id'] ?? null) === $id) {
                return self::labelFor($account);
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $account
     */
    protected static function labelFor(array $account): string
    {
        return trim(($account['bank'] ?? '').' - '.($account['title'] ?? ''), ' -');
    }
}
