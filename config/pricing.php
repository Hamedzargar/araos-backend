<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Dollar to Toman
    |--------------------------------------------------------------------------
    |
    | The single exchange rate used across supply and sale pricing. Dollar is
    | the source of truth for every calculation; toman values are snapshots of
    | the last price a human entered. A future scheduled job will refresh this
    | value from an external API.
    |
    */
    'dollar_to_toman' => 270000,
];
