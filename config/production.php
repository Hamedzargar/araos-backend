<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Production
    |--------------------------------------------------------------------------
    |
    | Auto-scheduled (customer) batches may only fill this share of a slot's
    | capacity; the rest is reserved as "critical" capacity for manual/admin
    | assignments.
    |
    */
    'auto_fill_rate' => 0.70,
    'critical_rate' => 0.30,

    /*
    | How far ahead the preview simulates production capacity (days). Beyond
    | this the preview returns over_horizon instead of an unrealistic date.
    */
    'horizon_days' => 60,

    /*
    | Process/buffer gap (days) between materials being ready and production
    | starting. Always applied, even when the main warehouse already covers the
    | materials. Production starts on `material_ready_date + buffer_days`.
    */
    'buffer_days' => 1,

    /*
    | How long (days) a supply order waits after a "missing/scrap" or fully
    | "rejected" warehouse approval before the team must decide (re-source or
    | split). Also the window during which a warehouse decision is pending.
    */
    'warehouse_buffer_days' => 1,

    /*
    | Fixed shift windows. `minutes` is the shift duration used for capacity
    | (start/end are display only).
    */
    'shifts' => [
        1 => ['label' => 'شیفت ۱', 'start' => '08:00', 'end' => '16:00', 'minutes' => 480],
        2 => ['label' => 'شیفت ۲', 'start' => '16:00', 'end' => '00:00', 'minutes' => 480],
        3 => ['label' => 'شیفت ۳', 'start' => '00:00', 'end' => '08:00', 'minutes' => 480],
    ],
];
