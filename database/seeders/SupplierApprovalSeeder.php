<?php

namespace Database\Seeders;

use App\Actions\Supplier\ApproveSupplierAction;
use App\Actions\Supplier\RejectSupplierAction;
use App\Models\Admin;
use App\Models\RejectionReason;
use App\Models\Supplier;
use Illuminate\Database\Seeder;

class SupplierApprovalSeeder extends Seeder
{
    public function run(): void
    {
        $admin = Admin::where('email', 'tester@ara.com')->first() ?? Admin::first();

        if (! $admin) {
            return;
        }

        auth('admin-api')->setUser($admin);

        $reason = RejectionReason::where('context', 'supplier')->first();

        $suppliers = Supplier::where('status', 'pending_approval')->orderBy('id')->get();

        foreach ($suppliers as $index => $supplier) {
            if ($index === 6 && $reason) {
                (new RejectSupplierAction)->execute(
                    $supplier,
                    $reason->getKey(),
                    'مدارک هویتی ناقص است.',
                );

                continue;
            }

            (new ApproveSupplierAction)->execute($supplier);
        }
    }
}
