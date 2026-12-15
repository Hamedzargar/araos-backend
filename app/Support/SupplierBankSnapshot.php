<?php

namespace App\Support;

use App\Models\Supplier;
use App\Models\SupplierBankAccount;
use Illuminate\Validation\ValidationException;

/**
 * Resolves the bank snapshot for a supply-order payment request. The snapshot is
 * stored on the request only; plain-text entries are never saved to the supplier.
 */
class SupplierBankSnapshot
{
    /**
     * @param  array<string, mixed>  $data
     * @return array<string, string|null>|null
     */
    public function resolve(Supplier $supplier, array $data): ?array
    {
        if (! empty($data['supplier_bank_account_id'])) {
            $account = $supplier->bankAccounts()->find($data['supplier_bank_account_id']);

            if (! $account) {
                throw ValidationException::withMessages([
                    'supplier_bank_account_id' => 'حساب بانکی انتخاب‌شده متعلق به این تامین‌کننده نیست.',
                ]);
            }

            return $this->fromAccount($account);
        }

        $plain = [
            'bank_name' => $data['bank_name'] ?? null,
            'account_holder' => $data['bank_account_holder'] ?? null,
            'account_number' => $data['bank_account_number'] ?? null,
            'card_number' => $data['bank_card_number'] ?? null,
            'sheba_number' => $data['bank_sheba_number'] ?? null,
        ];

        if (array_filter($plain, fn ($value) => $value !== null && $value !== '')) {
            return $plain;
        }

        $default = $supplier->bankAccounts()->where('is_default', true)->first()
            ?? $supplier->bankAccounts()->orderBy('id')->first();

        return $default ? $this->fromAccount($default) : null;
    }

    /**
     * @return array<string, string|null>
     */
    private function fromAccount(SupplierBankAccount $account): array
    {
        return [
            'bank_name' => $account->bank_name,
            'account_holder' => $account->account_holder,
            'account_number' => $account->account_number,
            'card_number' => $account->card_number,
            'sheba_number' => $account->sheba_number,
        ];
    }
}
