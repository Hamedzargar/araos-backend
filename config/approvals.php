<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Approval Workflows
    |--------------------------------------------------------------------------
    |
    | Maps each approvable context to its ordered list of approval steps.
    | Each context defines:
    |   - department_slug: the department the request originates from; the
    |     service resolves it (creating the department when missing), so the
    |     client never sends origin data — it is derived from the route/context.
    |   - steps: ordered list, each step defines:
    |       - order:  sequence position (1, 2, 3, ...)
    |       - title:  human-readable step label (snapshotted into approval_request_steps)
    |       - fields: record fields shown to the approver for this step
    |
    | The field arrays tell the API how to slice the full approvable record so
    | approvers only see the data relevant to the step they are reviewing.
    |
    */

    'supplier' => [
        'department_slug' => 'supply',
        'steps' => [
            [
                'order' => 1,
                'title' => 'اطلاعات هویتی',
                'fields' => [
                    'nature',
                    'company_name',
                    'registration_number',
                    'national_id',
                    'economic_code',
                    'supplier_name',
                    'national_code',
                    'name',
                    'legal_name',
                ],
            ],
            [
                'order' => 2,
                'title' => 'اطلاعات تماس و موقع',
                'fields' => [
                    'email',
                    'phone',
                    'head_office_address',
                    'warehouse_address',
                    'landline',
                    'mobile',
                    'second_landline',
                    'manager_name',
                    'manager_mobile',
                    'sales_contact_name',
                    'sales_contact_mobile',
                    'supplier_marketer_id',
                ],
            ],
            [
                'order' => 3,
                'title' => 'اطلاعات مالی',
                'fields' => [
                    'financial_manager_name',
                    'financial_manager_mobile',
                    'account_holder',
                    'account_number',
                    'card_number',
                    'sheba_number',
                    'vat_status',
                ],
            ],
        ],
    ],

];
