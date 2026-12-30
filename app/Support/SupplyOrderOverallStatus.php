<?php

namespace App\Support;

use App\Enums\DesignControlStatus;
use App\Enums\SupplyOrderPaymentOrderStatus;
use App\Enums\SupplyOrderRequestStatus;
use App\Enums\SupplyOrderStageKey;
use App\Enums\SupplyOrderStageStatus;
use App\Enums\SupplyOrderStatus;
use App\Enums\SupplyOrderWarehouseStatus;
use App\Models\SupplyOrder;
use Closure;
use Illuminate\Database\Eloquent\Builder;

/**
 * Derives the single overall status shown on supply-order lists/cards and
 * mirrors the same rules in SQL so list filtering and metrics never load every
 * order into memory.
 *
 * The PHP derivation (`for`/`derive`) stays the source of truth for a single
 * order; `apply`/`counts` are the SQL equivalent and must stay in sync with
 * `SupplyOrderStageState` and `SupplyOrderWorkflow`.
 */
class SupplyOrderOverallStatus
{
    public const CANCELLED = 'cancelled';

    public const COMPLETED = 'completed';

    /**
     * @return array{0: string, 1: string} [state, label]
     */
    public static function for(SupplyOrder $order, ?SupplyOrderStageKey $currentStage = null, ?array $currentState = null): array
    {
        if ($order->status === SupplyOrderStatus::Cancelled) {
            return [self::CANCELLED, 'لغو شده'];
        }

        if (! $order->relationLoaded('stages')) {
            return [$order->status?->value ?? 'unknown', $order->status?->label() ?? 'نامشخص'];
        }

        $currentStage ??= self::currentStage($order);

        if ($currentStage === null) {
            return [self::COMPLETED, 'تکمیل شده'];
        }

        $currentState ??= SupplyOrderStageState::for($order, $currentStage);

        return [$currentState['state'], $currentState['state_label']];
    }

    public static function derive(SupplyOrder $order): string
    {
        return self::for($order)[0];
    }

    public static function currentStage(SupplyOrder $order): ?SupplyOrderStageKey
    {
        if (! $order->relationLoaded('stages')) {
            return null;
        }

        $workflow = new SupplyOrderWorkflow;

        foreach (SupplyOrderWorkflow::ORDER as $key) {
            if (! $workflow->isDone($order, $key)) {
                return $key;
            }
        }

        return null;
    }

    /**
     * Filter a supply-order query by one or more derived overall statuses.
     *
     * @param  array<int, string>  $statuses
     */
    public static function apply(Builder $query, array $statuses): Builder
    {
        $statuses = array_values(array_unique($statuses));

        if ($statuses === []) {
            return $query;
        }

        return $query->where(function (Builder $query) use ($statuses) {
            foreach ($statuses as $status) {
                $query->orWhere(fn (Builder $q) => self::whereState($q, $status));
            }
        });
    }

    /**
     * @return array{all: int, pending: int, awaiting_design: int, awaiting_warehouse_receipt: int, cancelled: int}
     */
    public static function counts(Builder $query): array
    {
        $count = fn (array $statuses): int => self::apply(clone $query, $statuses)->count();

        return [
            'all' => (clone $query)->count(),
            'pending' => $count(['pending']),
            'awaiting_design' => $count(['awaiting_design', 'awaiting_supplier_design']),
            'awaiting_warehouse_receipt' => $count(['awaiting_warehouse_receipt']),
            'cancelled' => $count([self::CANCELLED]),
        ];
    }

    private static function whereState(Builder $query, string $status): void
    {
        if ($status === self::CANCELLED) {
            $query->where('status', SupplyOrderStatus::Cancelled->value);

            return;
        }

        $query->where('status', '!=', SupplyOrderStatus::Cancelled->value);

        match ($status) {
            self::COMPLETED => self::whereCompleted($query),
            'pending' => self::whereBuyingPending($query),
            'awaiting_design' => self::whereAwaitingDesign($query),
            'awaiting_supplier_design' => self::whereAwaitingSupplierDesign($query),
            'awaiting_feasibility' => self::whereAwaitingFeasibility($query),
            'awaiting_finance_requirement' => self::whereBuyingAfterComponent(
                $query,
                fn (Builder $q) => $q->whereNull('requires_finance_approval'),
            ),
            'ready_to_complete' => self::whereReadyToComplete($query),
            'awaiting_payment_request' => self::whereBuyingAfterComponent($query, function (Builder $q) {
                $q->where('requires_finance_approval', true);
                self::whereNoRequest($q);
            }),
            'payment_request_rejected' => self::whereBuyingAfterComponent($query, function (Builder $q) {
                $q->where('requires_finance_approval', true);
                $q->whereHas('latestRequest', fn (Builder $r) => $r->where('status', SupplyOrderRequestStatus::Rejected->value));
            }),
            'awaiting_finance_approval' => self::whereBuyingAfterComponent($query, function (Builder $q) {
                $q->where('requires_finance_approval', true);
                $q->whereHas('latestRequest', fn (Builder $r) => $r->whereNotIn('status', [
                    SupplyOrderRequestStatus::Rejected->value,
                    SupplyOrderRequestStatus::Approved->value,
                ]));
                self::whereNoFirstPaymentOrder($q);
            }),
            'awaiting_payment_order' => self::whereAwaitingPaymentOrder($query),
            'awaiting_payment' => self::whereAwaitingPayment($query),
            'awaiting_supplier_approval' => self::whereAwaitingSupplierApproval($query),
            'awaiting_delivery_date' => self::whereAwaitingDeliveryDate($query),
            'awaiting_warehouse_receipt' => self::whereAwaitingWarehouseReceipt($query),
            'awaiting_invoice_upload' => self::whereAwaitingInvoiceUpload($query),
            'rejected' => self::whereRejected($query),
            'done' => self::whereDoneState($query),
            default => $query->whereRaw('1 = 0'),
        };
    }

    private static function whereCompleted(Builder $query): void
    {
        foreach (SupplyOrderWorkflow::ORDER as $key) {
            self::whereStageDone($query, $key);
        }
    }

    private static function whereRejected(Builder $query): void
    {
        $query->where(function (Builder $q) {
            $previous = [];

            foreach (SupplyOrderWorkflow::ORDER as $key) {
                $q->orWhere(function (Builder $inner) use ($previous, $key) {
                    foreach ($previous as $prev) {
                        self::whereStageDone($inner, $prev);
                    }

                    self::whereStageStatus($inner, $key, SupplyOrderStageStatus::Rejected);
                });

                $previous[] = $key;
            }
        });
    }

    private static function whereStageStatus(Builder $query, SupplyOrderStageKey $key, SupplyOrderStageStatus $status): void
    {
        $query->whereExists(function ($sub) use ($key, $status) {
            $sub->selectRaw('1')
                ->from('supply_order_stages')
                ->whereColumn('supply_order_stages.supply_order_id', 'supply_orders.id')
                ->where('supply_order_stages.key', $key->value)
                ->where('supply_order_stages.status', $status->value);
        });
    }

    private static function whereNoStageStatus(Builder $query, SupplyOrderStageKey $key, SupplyOrderStageStatus $status): void
    {
        $query->whereNotExists(function ($sub) use ($key, $status) {
            $sub->selectRaw('1')
                ->from('supply_order_stages')
                ->whereColumn('supply_order_stages.supply_order_id', 'supply_orders.id')
                ->where('supply_order_stages.key', $key->value)
                ->where('supply_order_stages.status', $status->value);
        });
    }

    private static function whereStageDone(Builder $query, SupplyOrderStageKey $key): void
    {
        if ($key === SupplyOrderStageKey::InvoiceUpload) {
            self::whereInvoiceUploadDone($query);

            return;
        }

        self::whereStageStatus($query, $key, SupplyOrderStageStatus::Done);
    }

    private static function whereInvoiceUploadDone(Builder $query): void
    {
        self::whereNoStageStatus($query, SupplyOrderStageKey::InvoiceUpload, SupplyOrderStageStatus::Rejected);
        $query->where(function (Builder $q) {
            $q->where('settlement_method', 'cash')->orWhereNotNull('invoice_media_id');
        });
    }

    private static function whereNotStageDone(Builder $query, SupplyOrderStageKey $key): void
    {
        if ($key === SupplyOrderStageKey::InvoiceUpload) {
            $query->where(function (Builder $q) {
                self::whereStageStatus($q, SupplyOrderStageKey::InvoiceUpload, SupplyOrderStageStatus::Rejected);
                $q->orWhere(function (Builder $q) {
                    $q->where(function (Builder $q) {
                        $q->whereNull('settlement_method')->orWhere('settlement_method', '!=', 'cash');
                    })->whereNull('invoice_media_id');
                });
            });

            return;
        }

        self::whereNoStageStatus($query, $key, SupplyOrderStageStatus::Done);
    }

    private static function whereCurrentStage(Builder $query, SupplyOrderStageKey $target): void
    {
        foreach (SupplyOrderWorkflow::ORDER as $key) {
            if ($key === $target) {
                self::whereNotStageDone($query, $key);

                return;
            }

            self::whereStageDone($query, $key);
        }
    }

    private static function whereNoRequest(Builder $query): void
    {
        $query->whereNotExists(function ($sub) {
            $sub->selectRaw('1')
                ->from('supply_order_requests')
                ->whereColumn('supply_order_requests.supply_order_id', 'supply_orders.id');
        });
    }

    private static function whereBuyingBase(Builder $query): void
    {
        self::whereCurrentStage($query, SupplyOrderStageKey::Buying);
        self::whereNoStageStatus($query, SupplyOrderStageKey::Buying, SupplyOrderStageStatus::Rejected);
        $query->where(function (Builder $q) {
            self::whereNoStageStatus($q, SupplyOrderStageKey::Buying, SupplyOrderStageStatus::Pending);
            $q->orWhereExists(function ($sub) {
                $sub->selectRaw('1')
                    ->from('supply_order_requests')
                    ->whereColumn('supply_order_requests.supply_order_id', 'supply_orders.id');
            });
        });
    }

    private static function whereBuyingPending(Builder $query): void
    {
        self::whereCurrentStage($query, SupplyOrderStageKey::Buying);
        self::whereStageStatus($query, SupplyOrderStageKey::Buying, SupplyOrderStageStatus::Pending);
        self::whereNoRequest($query);
    }

    private static function whereBuyingAfterComponent(Builder $query, Closure $extra): void
    {
        self::whereBuyingBase($query);
        self::whereComponentPassed($query);
        $extra($query);
    }

    private static function whereComponentRequiresDesign(Builder $component): void
    {
        $component->where(function (Builder $c) {
            $c->where('is_branding', true)
                ->orWhere('is_custom_print', true)
                ->orWhere('is_cloud', true)
                ->orWhere(function (Builder $c) {
                    self::whereCheckModeMandatory($c);
                });
        });
    }

    private static function whereComponentDesignFirst(Builder $component): void
    {
        $component->where(function (Builder $c) {
            $c->where('is_branding', true)
                ->orWhere('is_custom_print', true)
                ->orWhere(function (Builder $c) {
                    self::whereCheckModeMandatory($c);
                    $c->whereExists(function ($sub) {
                        $sub->selectRaw('1')
                            ->from('invoice_item_components as alt')
                            ->whereColumn('alt.invoice_item_id', 'invoice_item_components.invoice_item_id')
                            ->where('alt.design_control_status', DesignControlStatus::Substituted->value);
                    });
                });
        });
    }

    private static function whereCheckModeMandatory(Builder $component): void
    {
        $component->whereNotNull('check_mode')->where('check_mode', 'mandatory');
    }

    private static function whereComponentDesignPending(Builder $component): void
    {
        $component->where(function (Builder $c) {
            self::whereComponentDesignFirst($c);
            $c->whereNull('approved_at');
        });
    }

    private static function whereComponentSupplierDesignNotApproved(Builder $component): void
    {
        $component->where(function (Builder $c) {
            $c->whereNull('supplier_design_approved')->orWhere('supplier_design_approved', false);
        });
    }

    private static function whereComponentDesignBlocked(Builder $component): void
    {
        $component->where(function (Builder $c) {
            self::whereComponentRequiresDesign($c);
            $c->where(function (Builder $c) {
                $c->where(function (Builder $c) {
                    self::whereComponentDesignPending($c);
                })->orWhere(function (Builder $c) {
                    self::whereComponentSupplierDesignNotApproved($c);
                });
            });
        });
    }

    private static function whereComponentPassed(Builder $query): void
    {
        $query->where(function (Builder $q) {
            $q->whereDoesntHave('component')
                ->orWhereHas('component', function (Builder $component) {
                    $component->where('supplier_approved', true);
                    $component->whereNot(function (Builder $c) {
                        self::whereComponentDesignBlocked($c);
                    });
                });
        });
    }

    private static function whereAwaitingDesign(Builder $query): void
    {
        self::whereBuyingBase($query);
        $query->whereHas('component', function (Builder $component) {
            self::whereComponentRequiresDesign($component);
            self::whereComponentDesignPending($component);
        });
    }

    private static function whereAwaitingSupplierDesign(Builder $query): void
    {
        self::whereBuyingBase($query);
        $query->whereHas('component', function (Builder $component) {
            self::whereComponentRequiresDesign($component);
            $component->whereNot(function (Builder $c) {
                self::whereComponentDesignPending($c);
            });
            self::whereComponentSupplierDesignNotApproved($component);
        });
    }

    private static function whereAwaitingFeasibility(Builder $query): void
    {
        self::whereBuyingBase($query);
        $query->whereHas('component', function (Builder $component) {
            $component->whereNot(function (Builder $c) {
                self::whereComponentDesignBlocked($c);
            });
            $component->where(function (Builder $c) {
                $c->whereNull('supplier_approved')->orWhere('supplier_approved', false);
            });
        });
    }

    private static function whereReadyToComplete(Builder $query): void
    {
        $query->where(function (Builder $q) {
            $q->where(function (Builder $q) {
                self::whereBuyingAfterComponent($q, function (Builder $q) {
                    $q->where(function (Builder $q) {
                        $q->where('requires_finance_approval', false)
                            ->orWhere(function (Builder $q) {
                                $q->where('requires_finance_approval', true);
                                $q->whereHas('latestRequest', fn (Builder $r) => $r->where('status', '!=', SupplyOrderRequestStatus::Rejected->value));
                                self::whereFirstPaymentOrder($q, function ($po) {
                                    $po->where('po.status', SupplyOrderPaymentOrderStatus::Paid->value)
                                        ->whereNotNull('po.supplier_approved_at');
                                });
                            });
                    });
                });
            })->orWhere(function (Builder $q) {
                self::whereCurrentStage($q, SupplyOrderStageKey::WarehouseApproval);
                self::whereNoStageStatus($q, SupplyOrderStageKey::WarehouseApproval, SupplyOrderStageStatus::Rejected);
                $q->whereNotNull('promised_delivery_date')
                    ->where('warehouse_status', SupplyOrderWarehouseStatus::Accepted->value);
            });
        });
    }

    private static function whereAwaitingPaymentOrder(Builder $query): void
    {
        $query->where(function (Builder $q) {
            $q->where(function (Builder $q) {
                self::whereBuyingAfterComponent($q, function (Builder $q) {
                    $q->where('requires_finance_approval', true);
                    $q->whereHas('latestRequest', fn (Builder $r) => $r->where('status', SupplyOrderRequestStatus::Approved->value));
                    self::whereNoFirstPaymentOrder($q);
                });
            })->orWhere(function (Builder $q) {
                self::whereFinalSettlementBase($q, function (Builder $q) {
                    $q->where(function (Builder $q) {
                        self::whereNoActivePaymentOrder($q);
                        $q->orWhere(function (Builder $q) {
                            self::whereNoActivePaymentOrderNotPaid($q);
                            self::whereNoActivePaymentOrderNotSupplierApproved($q);
                        });
                    });
                });
            });
        });
    }

    private static function whereAwaitingPayment(Builder $query): void
    {
        $query->where(function (Builder $q) {
            $q->where(function (Builder $q) {
                self::whereBuyingAfterComponent($q, function (Builder $q) {
                    $q->where('requires_finance_approval', true);
                    $q->whereHas('latestRequest', fn (Builder $r) => $r->where('status', '!=', SupplyOrderRequestStatus::Rejected->value));
                    self::whereFirstPaymentOrder($q, function ($po) {
                        $po->where('po.status', '!=', SupplyOrderPaymentOrderStatus::Paid->value);
                    });
                });
            })->orWhere(function (Builder $q) {
                self::whereFinalSettlementBase($q, function (Builder $q) {
                    $q->whereExists(function ($sub) {
                        $sub->selectRaw('1')
                            ->from('supply_order_payment_orders as po')
                            ->whereRaw('po.supply_order_request_id = '.self::latestRequestIdSql())
                            ->whereNotIn('po.status', [
                                SupplyOrderPaymentOrderStatus::Rejected->value,
                                SupplyOrderPaymentOrderStatus::Cancelled->value,
                            ])
                            ->where('po.status', '!=', SupplyOrderPaymentOrderStatus::Paid->value);
                    });
                });
            });
        });
    }

    private static function whereAwaitingSupplierApproval(Builder $query): void
    {
        $query->where(function (Builder $q) {
            $q->where(function (Builder $q) {
                self::whereBuyingAfterComponent($q, function (Builder $q) {
                    $q->where('requires_finance_approval', true);
                    self::whereFirstPaymentOrder($q, function ($po) {
                        $po->where('po.status', SupplyOrderPaymentOrderStatus::Paid->value)
                            ->whereNull('po.supplier_approved_at');
                    });
                });
            })->orWhere(function (Builder $q) {
                self::whereFinalSettlementBase($q, function (Builder $q) {
                    self::whereNoActivePaymentOrderNotPaid($q);
                    $q->whereExists(function ($sub) {
                        $sub->selectRaw('1')
                            ->from('supply_order_payment_orders as po')
                            ->whereRaw('po.supply_order_request_id = '.self::latestRequestIdSql())
                            ->whereNotIn('po.status', [
                                SupplyOrderPaymentOrderStatus::Rejected->value,
                                SupplyOrderPaymentOrderStatus::Cancelled->value,
                            ])
                            ->whereNull('po.supplier_approved_at');
                    });
                });
            });
        });
    }

    private static function whereAwaitingDeliveryDate(Builder $query): void
    {
        $query->where(function (Builder $q) {
            foreach ([SupplyOrderStageKey::WarehouseDelivery, SupplyOrderStageKey::WarehouseApproval] as $stage) {
                $q->orWhere(function (Builder $q) use ($stage) {
                    self::whereCurrentStage($q, $stage);
                    self::whereNoStageStatus($q, $stage, SupplyOrderStageStatus::Rejected);
                    $q->whereNull('promised_delivery_date');
                });
            }
        });
    }

    private static function whereAwaitingWarehouseReceipt(Builder $query): void
    {
        $query->where(function (Builder $q) {
            $q->where(function (Builder $q) {
                self::whereCurrentStage($q, SupplyOrderStageKey::WarehouseDelivery);
                self::whereNoStageStatus($q, SupplyOrderStageKey::WarehouseDelivery, SupplyOrderStageStatus::Rejected);
                $q->whereNotNull('promised_delivery_date');
            })->orWhere(function (Builder $q) {
                self::whereCurrentStage($q, SupplyOrderStageKey::WarehouseApproval);
                self::whereNoStageStatus($q, SupplyOrderStageKey::WarehouseApproval, SupplyOrderStageStatus::Rejected);
                $q->whereNotNull('promised_delivery_date')->whereNull('warehouse_status');
            });
        });
    }

    private static function whereAwaitingInvoiceUpload(Builder $query): void
    {
        self::whereCurrentStage($query, SupplyOrderStageKey::InvoiceUpload);
        self::whereNoStageStatus($query, SupplyOrderStageKey::InvoiceUpload, SupplyOrderStageStatus::Rejected);
        self::whereNoStageStatus($query, SupplyOrderStageKey::InvoiceUpload, SupplyOrderStageStatus::Done);
        $query->where(function (Builder $q) {
            $q->whereNull('settlement_method')->orWhere('settlement_method', '!=', 'cash');
        })->whereNull('invoice_media_id');
    }

    private static function whereDoneState(Builder $query): void
    {
        $query->where(function (Builder $q) {
            $q->where(function (Builder $q) {
                self::whereCurrentStage($q, SupplyOrderStageKey::WarehouseApproval);
                self::whereNoStageStatus($q, SupplyOrderStageKey::WarehouseApproval, SupplyOrderStageStatus::Rejected);
                $q->whereNotNull('promised_delivery_date')
                    ->whereIn('warehouse_status', [
                        SupplyOrderWarehouseStatus::AcceptedWithIssues->value,
                        SupplyOrderWarehouseStatus::Rejected->value,
                    ]);
            })->orWhere(function (Builder $q) {
                self::whereCurrentStage($q, SupplyOrderStageKey::InvoiceUpload);
                self::whereStageStatus($q, SupplyOrderStageKey::InvoiceUpload, SupplyOrderStageStatus::Done);
            })->orWhere(function (Builder $q) {
                self::whereCurrentStage($q, SupplyOrderStageKey::FinalSettlement);
                self::whereNoStageStatus($q, SupplyOrderStageKey::FinalSettlement, SupplyOrderStageStatus::Rejected);
                $q->where(function (Builder $q) {
                    self::whereIsFree($q);
                    $q->orWhere(function (Builder $q) {
                        self::whereFinalSettlementPaid($q);
                    });
                });
            });
        });
    }

    private static function whereFinalSettlementBase(Builder $query, Closure $extra): void
    {
        self::whereCurrentStage($query, SupplyOrderStageKey::FinalSettlement);
        self::whereNoStageStatus($query, SupplyOrderStageKey::FinalSettlement, SupplyOrderStageStatus::Rejected);
        $query->whereNot(function (Builder $q) {
            self::whereIsFree($q);
        });
        $query->whereNot(function (Builder $q) {
            self::whereFinalSettlementPaid($q);
        });
        $extra($query);
    }

    private static function whereIsFree(Builder $query): void
    {
        $amount = self::isFreeAmountSql();

        $query->whereNotNull('parent_supply_order_id')
            ->whereRaw("({$amount}) is not null and ({$amount}) <= 0");
    }

    private static function whereFinalSettlementPaid(Builder $query): void
    {
        $requested = self::requestedAmountSql();
        $approvedSum = self::approvedSumSql();
        $activeCount = self::activeCountSql();
        $approvedCount = self::approvedCountSql();

        $query->where(function (Builder $q) use ($requested, $approvedSum, $activeCount, $approvedCount) {
            $q->whereRaw("({$requested}) is not null and ({$approvedSum}) >= ({$requested})")
                ->orWhereRaw("({$requested}) is null and ({$approvedCount}) > 0 and ({$approvedCount}) = ({$activeCount})");
        });
    }

    private static function whereNoFirstPaymentOrder(Builder $query): void
    {
        $query->whereNotExists(function ($sub) {
            $sub->selectRaw('1')
                ->from('supply_order_payment_orders as po')
                ->whereColumn('po.supply_order_id', 'supply_orders.id')
                ->whereRaw('po.supply_order_request_id = '.self::latestRequestIdSql())
                ->whereNotIn('po.status', [
                    SupplyOrderPaymentOrderStatus::Rejected->value,
                    SupplyOrderPaymentOrderStatus::Cancelled->value,
                ]);
        });
    }

    private static function whereFirstPaymentOrder(Builder $query, Closure $callback): void
    {
        $query->whereExists(function ($sub) use ($callback) {
            $sub->selectRaw('1')
                ->from('supply_order_payment_orders as po')
                ->whereColumn('po.supply_order_id', 'supply_orders.id')
                ->whereRaw('po.supply_order_request_id = '.self::latestRequestIdSql())
                ->whereNotIn('po.status', [
                    SupplyOrderPaymentOrderStatus::Rejected->value,
                    SupplyOrderPaymentOrderStatus::Cancelled->value,
                ])
                ->whereRaw(
                    'po.id = (select min(po2.id) from supply_order_payment_orders as po2 where po2.supply_order_request_id = po.supply_order_request_id and po2.status not in (?, ?))',
                    [
                        SupplyOrderPaymentOrderStatus::Rejected->value,
                        SupplyOrderPaymentOrderStatus::Cancelled->value,
                    ],
                );

            $callback($sub);
        });
    }

    private static function whereNoActivePaymentOrder(Builder $query): void
    {
        $query->whereNotExists(function ($sub) {
            $sub->selectRaw('1')
                ->from('supply_order_payment_orders as po')
                ->whereRaw('po.supply_order_request_id = '.self::latestRequestIdSql())
                ->whereNotIn('po.status', [
                    SupplyOrderPaymentOrderStatus::Rejected->value,
                    SupplyOrderPaymentOrderStatus::Cancelled->value,
                ]);
        });
    }

    private static function whereNoActivePaymentOrderNotPaid(Builder $query): void
    {
        $query->whereNotExists(function ($sub) {
            $sub->selectRaw('1')
                ->from('supply_order_payment_orders as po')
                ->whereRaw('po.supply_order_request_id = '.self::latestRequestIdSql())
                ->whereNotIn('po.status', [
                    SupplyOrderPaymentOrderStatus::Rejected->value,
                    SupplyOrderPaymentOrderStatus::Cancelled->value,
                ])
                ->where('po.status', '!=', SupplyOrderPaymentOrderStatus::Paid->value);
        });
    }

    private static function whereNoActivePaymentOrderNotSupplierApproved(Builder $query): void
    {
        $query->whereNotExists(function ($sub) {
            $sub->selectRaw('1')
                ->from('supply_order_payment_orders as po')
                ->whereRaw('po.supply_order_request_id = '.self::latestRequestIdSql())
                ->whereNotIn('po.status', [
                    SupplyOrderPaymentOrderStatus::Rejected->value,
                    SupplyOrderPaymentOrderStatus::Cancelled->value,
                ])
                ->whereNull('po.supplier_approved_at');
        });
    }

    private static function latestRequestIdSql(): string
    {
        return '(select max(r.id) from supply_order_requests as r where r.supply_order_id = supply_orders.id)';
    }

    private static function requestedAmountSql(): string
    {
        $latest = self::latestRequestIdSql();
        $rejected = self::quote(SupplyOrderRequestStatus::Rejected->value);

        return "coalesce((select coalesce(r.requested_amount, r.document_amount) from supply_order_requests as r where r.id = {$latest} and r.status <> {$rejected}), supply_orders.document_amount)";
    }

    private static function isFreeAmountSql(): string
    {
        $latest = self::latestRequestIdSql();
        $rejected = self::quote(SupplyOrderRequestStatus::Rejected->value);

        return "coalesce((select r.document_amount from supply_order_requests as r where r.id = {$latest} and r.status <> {$rejected}), supply_orders.document_amount, (select r.requested_amount from supply_order_requests as r where r.id = {$latest} and r.status <> {$rejected}))";
    }

    private static function approvedSumSql(): string
    {
        $latest = self::latestRequestIdSql();
        $excluded = self::excludedPaymentStatusesSql();

        return "(select coalesce(sum(po.amount), 0) from supply_order_payment_orders as po where po.supply_order_request_id = {$latest} and po.status not in ({$excluded}) and po.supplier_approved_at is not null)";
    }

    private static function activeCountSql(): string
    {
        $latest = self::latestRequestIdSql();
        $excluded = self::excludedPaymentStatusesSql();

        return "(select count(*) from supply_order_payment_orders as po where po.supply_order_request_id = {$latest} and po.status not in ({$excluded}))";
    }

    private static function approvedCountSql(): string
    {
        $latest = self::latestRequestIdSql();
        $excluded = self::excludedPaymentStatusesSql();

        return "(select count(*) from supply_order_payment_orders as po where po.supply_order_request_id = {$latest} and po.status not in ({$excluded}) and po.supplier_approved_at is not null)";
    }

    private static function excludedPaymentStatusesSql(): string
    {
        return self::quote(SupplyOrderPaymentOrderStatus::Rejected->value).', '.self::quote(SupplyOrderPaymentOrderStatus::Cancelled->value);
    }

    private static function quote(string $value): string
    {
        return "'".str_replace("'", "''", $value)."'";
    }
}
