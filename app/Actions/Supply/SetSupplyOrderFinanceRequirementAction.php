<?php

namespace App\Actions\Supply;

use App\Enums\SupplyOrderFinanceStatus;
use App\Enums\SupplyOrderRequestStatus;
use App\Enums\SupplyOrderStatus;
use App\Models\Admin;
use App\Models\SupplyOrder;
use App\Support\NotificationCatalog;
use App\Support\Notifier;
use App\Support\SupplyOrderSystemAmount;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SetSupplyOrderFinanceRequirementAction
{
    public function execute(SupplyOrder $order, bool $requiresFinanceApproval, ?int $adminId = null): SupplyOrder
    {
        if ($order->status === SupplyOrderStatus::Cancelled) {
            throw ValidationException::withMessages([
                'requires_finance_approval' => 'برای سفارش تامین لغو شده امکان تعیین نیاز مالی وجود ندارد.',
            ]);
        }

        if ($order->isFree()) {
            throw ValidationException::withMessages([
                'requires_finance_approval' => 'این سفارش تامین رایگان است و نیازی به تایید مالی ندارد.',
            ]);
        }

        return DB::transaction(function () use ($order, $requiresFinanceApproval, $adminId) {
            $hasActive = $order->requests()
                ->whereIn('status', [
                    SupplyOrderRequestStatus::Pending->value,
                    SupplyOrderRequestStatus::Approved->value,
                ])
                ->exists();

            if ($hasActive) {
                throw ValidationException::withMessages([
                    'requires_finance_approval' => 'پس از ایجاد درخواست پرداخت قابل تغییر نیست.',
                ]);
            }

            if (! $requiresFinanceApproval) {
                // Idempotent: repeated calls must not create duplicate requests.
                $existing = $order->requests()
                    ->where('status', SupplyOrderRequestStatus::NotRequired->value)
                    ->first();

                if ($existing) {
                    return $order->fresh(['latestRequest']);
                }

                $order->update([
                    'requires_finance_approval' => false,
                    'finance_requirement_set_by' => $adminId,
                    'finance_requirement_set_at' => now(),
                ]);

                $order->requests()->create([
                    'document_amount' => null,
                    'requested_amount' => null,
                    'system_amount' => (new SupplyOrderSystemAmount)->calculate($order),
                    'approval_mode' => 'automatic',
                    'status' => SupplyOrderRequestStatus::NotRequired->value,
                    'approved_by' => $adminId,
                    'approved_at' => now(),
                    'created_by' => $adminId,
                ]);

                (new MarkSupplyOrderFinanceApprovedAction)->execute($order, $adminId);
                (new CompleteSupplyOrderBuyingAction)->execute($order);

                $this->notifyFinanceRequirement($order, false, $adminId);

                return $order->fresh(['latestRequest']);
            }

            $hasNotRequired = $order->requests()
                ->where('status', SupplyOrderRequestStatus::NotRequired->value)
                ->exists();

            if ($hasNotRequired) {
                throw ValidationException::withMessages([
                    'requires_finance_approval' => 'این سفارش قبلاً بدون نیاز به تایید مالی ثبت شده است.',
                ]);
            }

            $order->update([
                'requires_finance_approval' => true,
                'finance_requirement_set_by' => $adminId,
                'finance_requirement_set_at' => now(),
                'finance_status' => SupplyOrderFinanceStatus::PendingPaymentRequest->value,
            ]);

            $this->notifyFinanceRequirement($order, true, $adminId);

            return $order->fresh();
        });
    }

    private function notifyFinanceRequirement(SupplyOrder $order, bool $requiresFinanceApproval, ?int $adminId): void
    {
        $actor = $adminId ? Admin::find($adminId) : Notifier::actor();

        Notifier::toAdmins(
            Notifier::withPermission(
                'finance.supply-order-payment-requests.manage',
                'finance.supply-order-payment-requests.view',
                'supply.manager',
                'supply.printed-manager',
            ),
            NotificationCatalog::supplyOrderFinanceRequirementSet($order, $requiresFinanceApproval, $actor),
            $actor,
        );
    }
}
