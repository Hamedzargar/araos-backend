<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Showroom availability
    |--------------------------------------------------------------------------
    |
    | Slot duration and the rolling generation horizon for the showroom
    | availability generator (weekly template + dated exceptions -> slots).
    |
    */
    'slot_minutes' => (int) env('SHOWROOM_SLOT_MINUTES', 60),
    'horizon_days' => (int) env('SHOWROOM_HORIZON_DAYS', 14),
];
