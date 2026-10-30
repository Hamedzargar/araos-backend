<?php

namespace App\Actions\Wallet;

use App\Enums\WalletTransactionType;
use App\Models\CustomerWallet;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Credits a customer's wallet and records the ledger row. The balance and the
 * ledger are written in one transaction so they never drift.
 */
class CreditCustomerWalletAction
{
    public function execute(
        int $customerId,
        float $amount,
        ?Model $reference = null,
        ?string $notes = null,
        ?int $createdBy = null,
    ): CustomerWallet {
        return DB::transaction(function () use ($customerId, $amount, $reference, $notes, $createdBy) {
            $wallet = CustomerWallet::firstOrCreate(
                ['customer_id' => $customerId],
                ['balance' => 0],
            );

            $wallet->increment('balance', $amount);

            $wallet->transactions()->create([
                'type' => WalletTransactionType::Credit->value,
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
