<?php

namespace App\Actions\Supply;

use App\Models\Admin;
use App\Models\SupplyOrder;
use App\Notifications\SupplyOrderDeliveryDateChangedNotification;
use App\Support\SaleAccess;
use Illuminate\Database\Eloquent\Builder;

/**
 * Notifies the order's negotiator and the super-negotiators when an operation
 * decision changes the order's delivery date.
 */
class NotifySupplyOrderDeliveryDateChangedAction
{
    public function execute(SupplyOrder $order, string $newDate, ?Admin $actor = null): void
    {
        $order->loadMissing('invoice.lead.admin', 'invoice.creator');

        $invoice = $order->invoice;
        $negotiator = $invoice?->lead?->admin ?? $invoice?->creator;

        $recipients = collect();

        if ($negotiator !== null) {
            $recipients->push($negotiator);
        }

        $superNegotiators = Admin::query()
            ->where('is_active', true)
            ->where(function (Builder $query) {
                $query->whereHas('directPermissions', fn (Builder $p) => $p->where('name', SaleAccess::SUPER_NEGOTIATOR))
                    ->orWhereHas('globalRoles.permissions', fn (Builder $p) => $p->where('name', SaleAccess::SUPER_NEGOTIATOR));
            })
            ->get();

        $recipients = $recipients
            ->merge($superNegotiators)
            ->unique(fn (Admin $admin) => $admin->getKey())
            ->reject(fn (Admin $admin) => $actor !== null && $admin->getKey() === $actor->getKey());

        foreach ($recipients as $recipient) {
            $recipient->notify(new SupplyOrderDeliveryDateChangedNotification($order, $newDate, $actor));
        }
    }
}
