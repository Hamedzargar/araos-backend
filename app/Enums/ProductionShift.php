<?php

namespace App\Enums;

enum ProductionShift: int
{
    case One = 1;
    case Two = 2;
    case Three = 3;

    public function label(): string
    {
        return match ($this) {
            self::One => 'شیفت ۱',
            self::Two => 'شیفت ۲',
            self::Three => 'شیفت ۳',
        };
    }

    /**
     * Shift duration in minutes (from config).
     */
    public function minutes(): int
    {
        return (int) (config("production.shifts.{$this->value}.minutes") ?? 0);
    }

    /**
     * Shift start time (from config), e.g. 08:00.
     */
    public function start(): ?string
    {
        return config("production.shifts.{$this->value}.start");
    }

    /**
     * Shift end time (from config), e.g. 16:00.
     */
    public function end(): ?string
    {
        return config("production.shifts.{$this->value}.end");
    }
}
