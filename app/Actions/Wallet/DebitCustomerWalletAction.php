<?php

namespace App\Actions\Wallet;

use App\Enums\WalletTransactionType;
use App\Models\CustomerWallet;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Debits a customer's wallet and records the ledger row. The balance and the
 * ledger are written in one transaction so they never drift.
 */
class DebitCustomerWalletAction
{
    public function execute(
        int $customerId,
        float $amount,
        ?Model $reference = null,
        ?string $notes = null,
        ?int $createdBy = null,
    ): CustomerWallet {
        return DB::transaction(function () use ($customerId, $amount, $reference, $notes, $createdBy) {
            $wallet = CustomerWallet::query()
                ->where('customer_id', $customerId)
                ->lockForUpdate()
                ->first();

            if (! $wallet || (float) $wallet->balance < $amount) {
                throw ValidationException::withMessages([
                    'amount' => 'موجودی کیف پول مشتری کافی نیست.',
                ]);
            }

            $wallet->decrement('balance', $amount);

            $wallet->transactions()->create([
                'type' => WalletTransactionType::Debit->value,
                'amount' => $amount,
                'reference_type' => $reference?->getMorphClass(),
                'reference_id' => $reference?->getKey(),
                'notes' => $notes,
                'created_by' => $createdBy,
            ]);

            return $wallet->fresh();
        });
    }
}
