<?php

namespace App\Enums;

enum PreferredInteractionType: string
{
    case Showroom = 'showroom';
    case CustomerSite = 'customer_site';
    case FastTrack = 'fast_track';

    public function label(): string
    {
        return match ($this) {
            self::Showroom => 'شوروم',
            self::CustomerSite => 'محل مشتری',
            self::FastTrack => 'فست‌ترک',
        };
    }
}
