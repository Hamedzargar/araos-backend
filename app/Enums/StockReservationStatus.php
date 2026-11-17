<?php

namespace App\Enums;

enum StockReservationStatus: string
{
    case Pending = 'pending';
    case Reserved = 'reserved';
    case Issued = 'issued';
    case Released = 'released';
}
