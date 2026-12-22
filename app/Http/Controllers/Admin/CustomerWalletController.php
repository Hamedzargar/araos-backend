<?php

namespace App\Http\Controllers\Admin;

use App\Enums\WalletTransactionType;
use App\Http\Controllers\Controller;
use App\Http\Resources\WalletTransactionResource;
use App\Models\Customer;
use App\Models\WalletTransaction;
use App\Rules\JalaliDate as JalaliDateRule;
use App\Support\ApiResponse;
use App\Support\JalaliDate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CustomerWalletController extends Controller
{
    public function show(Customer $customer): JsonResponse
    {
        $this->authorize('view', $customer);

        $wallet = $customer->wallet;

        $base = WalletTransaction::query()
            ->where('customer_wallet_id', $wallet?->id ?? 0);

        $totalCredit = (float) (clone $base)
            ->where('type', WalletTransactionType::Credit->value)
            ->sum('amount');

        $totalDebit = (float) (clone $base)
            ->where('type', WalletTransactionType::Debit->value)
            ->sum('amount');

        return ApiResponse::success([
            'customer_id' => $customer->id,
            'balance' => (float) ($wallet?->balance ?? 0),
            'total_credit' => $totalCredit,
            'total_debit' => $totalDebit,
            'transactions_count' => (clone $base)->count(),
        ]);
    }

    public function transactions(Request $request, Customer $customer): JsonResponse
    {
        $this->authorize('view', $customer);

        $request->validate([
            'type' => ['sometimes', 'in:credit,debit'],
            'from' => ['sometimes', new JalaliDateRule],
            'to' => ['sometimes', new JalaliDateRule],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $wallet = $customer->wallet;

        if (! $wallet) {
            return ApiResponse::success([], [
                'current_page' => 1,
                'last_page' => 1,
                'per_page' => $request->integer('per_page', 15),
                'total' => 0,
                'from' => null,
                'to' => null,
            ]);
        }

        $ledger = WalletTransaction::query()
            ->where('customer_wallet_id', $wallet->id)
            ->select('wallet_transactions.*')
            ->selectRaw("SUM(CASE WHEN type = 'credit' THEN amount ELSE -amount END) OVER (ORDER BY id) AS balance_after");

        $query = WalletTransaction::query()
            ->fromSub($ledger, 'wallet_transactions')
            ->with(['reference', 'creator'])
            ->when($request->filled('type'), fn ($q) => $q->where('type', $request->input('type')))
            ->when($request->filled('from'), function ($q) use ($request) {
                $from = JalaliDate::parseDateInput($request->input('from'));

                if ($from) {
                    $q->whereDate('created_at', '>=', $from);
                }
            })
            ->when($request->filled('to'), function ($q) use ($request) {
                $to = JalaliDate::parseDateInput($request->input('to'));

                if ($to) {
                    $q->whereDate('created_at', '<=', $to);
                }
            });

        $transactions = $query
            ->orderByDesc('id')
            ->paginate($request->integer('per_page', 15));

        return ApiResponse::success(
            WalletTransactionResource::collection($transactions),
            ApiResponse::paginationMeta($transactions)
        );
    }
}
