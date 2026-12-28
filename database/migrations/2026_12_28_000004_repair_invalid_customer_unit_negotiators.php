<?php

use App\Models\Admin;
use App\Models\CustomerUnitNegotiator;
use App\Support\SaleAccess;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * sady: ردیف‌های customer_unit_negotiators که به کاربر غیرکارشناس فروش اشاره
     * می‌کنند به یک کارشناس فروش معتبر (اولویت sales-specialist) اصلاح می‌شوند.
     */
    public function up(): void
    {
        $invalid = CustomerUnitNegotiator::query()
            ->with('admin')
            ->get()
            ->filter(fn (CustomerUnitNegotiator $binding) => ! $binding->admin
                || ! SaleAccess::isAssignableNegotiator($binding->admin));

        if ($invalid->isEmpty()) {
            return;
        }

        $preferred = Admin::query()
            ->where('is_active', true)
            ->whereHas('globalRoles', fn ($query) => $query->where('name', 'sales-specialist'))
            ->orderBy('id')
            ->first();

        if (! $preferred) {
            $preferred = SaleAccess::scopeAssignableNegotiators(Admin::query())
                ->orderBy('id')
                ->first();
        }

        if (! $preferred) {
            return;
        }

        foreach ($invalid as $binding) {
            $binding->update([
                'admin_id' => $preferred->id,
                'assigned_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        // sady: اصلاح دادهٔ نامعتبر برگشت‌پذیر نیست.
    }
};
