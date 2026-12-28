<?php

namespace App\Actions\Crm;

use App\Models\CustomerUnitCrmSpecialist;

class ResolveCustomerUnitCrmSpecialistAction
{
    public function execute(int $customerId, string $organizationUnit, int $adminId, ?int $assignedBy = null): CustomerUnitCrmSpecialist
    {
        return CustomerUnitCrmSpecialist::updateOrCreate(
            [
                'customer_id' => $customerId,
                'organization_unit' => $organizationUnit,
            ],
            [
                'admin_id' => $adminId,
                'assigned_by' => $assignedBy,
                'assigned_at' => now(),
            ],
        );
    }
}
