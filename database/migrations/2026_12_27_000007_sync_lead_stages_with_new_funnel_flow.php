<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * sady: با منطق جدید، لید تا مصرف کد در funnel_3 می‌ماند و بعد از ثبت
     * پیش‌فاکتور وارد funnel_4 (پیش‌فاکتور) و با ۷۰٪ پرداخت وارد funnel_5
     * (پیش‌فاکتور رسمی) و با تسویه وارد invoiced (فاکتور رسمی) می‌شود.
     */
    public function up(): void
    {
        $threshold = round((float) config('pricing.invoice_conversion_threshold', 0.70) * 100, 2);

        // لیدهای قدیمی funnel_5 / funnel_4 که پیش‌فاکتورشان صادر شده را بر اساس پرداخت همگام کن
        $invoicedLeads = DB::table('leads')
            ->whereIn('stage', ['funnel_4', 'funnel_5'])
            ->whereNotNull('pre_invoice_created_at')
            ->get(['id']);

        foreach ($invoicedLeads as $row) {
            $invoice = DB::table('invoices')
                ->where('lead_id', $row->id)
                ->where('status', '!=', 'cancelled')
                ->orderByDesc('id')
                ->first(['id', 'total']);

            if (! $invoice) {
                continue;
            }

            $couponDiscount = (float) DB::table('invoice_payments')
                ->where('invoice_id', $invoice->id)
                ->where('method', 'coupon')
                ->where('status', 'paid')
                ->sum('amount');

            $base = max(0, (float) $invoice->total - $couponDiscount);

            $paid = (float) DB::table('invoice_payments')
                ->where('invoice_id', $invoice->id)
                ->where('status', 'paid')
                ->whereNull('credit_id')
                ->where('method', '!=', 'coupon')
                ->sum('amount');

            $paid += (float) DB::table('credits')
                ->where('invoice_id', $invoice->id)
                ->whereIn('status', ['consumed', 'paid'])
                ->sum('approved_amount');

            if ($base <= 0 || $paid >= $base) {
                $stage = 'invoiced';
            } elseif (round($paid / $base * 100, 2) >= $threshold) {
                $stage = 'funnel_5';
            } else {
                $stage = 'funnel_4';
            }

            DB::table('leads')->where('id', $row->id)->update([
                'stage' => $stage,
                'updated_at' => now(),
            ]);
        }

        // لیدهای قدیمی funnel_4 که کد صادر شده ولی هنوز پیش‌فاکتوری ثبت نشده → برگشت به funnel_3
        $pendingCodeLeads = DB::table('leads')
            ->where('stage', 'funnel_4')
            ->whereNull('pre_invoice_created_at')
            ->pluck('id');

        foreach ($pendingCodeLeads as $leadId) {
            $hasBlockingInvoice = DB::table('invoices')
                ->where('lead_id', $leadId)
                ->where(function ($query) {
                    $query->where('status', '!=', 'cancelled')
                        ->orWhere(function ($q) {
                            $q->where('status', 'cancelled')
                                ->where(function ($inner) {
                                    $inner->whereExists(fn ($s) => $s->selectRaw('1')->from('production_batches')
                                        ->join('invoice_items', 'invoice_items.id', '=', 'production_batches.invoice_item_id')
                                        ->whereColumn('invoice_items.invoice_id', 'invoices.id'))
                                        ->orWhereExists(fn ($s) => $s->selectRaw('1')->from('design_projects')
                                            ->join('invoice_items', 'invoice_items.id', '=', 'design_projects.invoice_item_id')
                                            ->whereColumn('invoice_items.invoice_id', 'invoices.id'))
                                        ->orWhereExists(fn ($s) => $s->selectRaw('1')->from('supply_orders')
                                            ->whereColumn('supply_orders.invoice_id', 'invoices.id'));
                                });
                        });
                })
                ->exists();

            if ($hasBlockingInvoice) {
                continue;
            }

            DB::table('leads')->where('id', $leadId)->update([
                'stage' => 'funnel_3',
                'updated_at' => now(),
            ]);

            DB::table('lead_assignments')
                ->where('lead_id', $leadId)
                ->where('stage', 'funnel_4')
                ->update(['stage' => 'funnel_3']);
        }
    }

    public function down(): void
    {
        // Irreversible: stage recalculation is one-way.
    }
};
