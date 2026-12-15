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
                    'legal_name',
                    'supplier_name',
                    'registration_number',
                    'national_id',
                    'national_code',
                    'economic_code',
                    'name',
                    'contact_name',
                ],
            ],
            [
                'order' => 2,
                'title' => 'اطلاعات تماس و موقع',
                'fields' => [
                    'email',
                    'head_office_address',
                    'warehouse_address',
                    'landline',
                    'supplier_marketer_id',
                ],
            ],
            [
                'order' => 3,
                'title' => 'اطلاعات مالی',
                'fields' => [
                    'financial_manager_name',
                    'financial_manager_mobile',
                    'bank_accounts',
                ],
            ],
        ],
    ],

];
