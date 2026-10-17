<?php

namespace App\Enums;

enum ShowroomSlotStatus: string
{
    case Available = 'available';
    case Blocked = 'blocked';
    case Booked = 'booked';
    case Reserved = 'reserved';
    case Holiday = 'holiday';
    case Closed = 'closed';

    public function label(): string
    {
        return match ($this) {
            self::Available => 'آزاد',
            self::Blocked => 'مسدود',
            self::Booked => 'رزرو شده',
            self::Reserved => 'نگه‌داشته شده',
            self::Holiday => 'تعطیل',
            self::Closed => 'بسته',
        };
    }
}
