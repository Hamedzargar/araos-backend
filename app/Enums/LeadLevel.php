<?php

namespace App\Enums;

enum LeadLevel: string
{
    case Diamond = 'diamond';
    case Golden = 'golden';
    case Silver = 'silver';
    case Stone = 'stone';

    public function label(): string
    {
        return match ($this) {
            self::Diamond => 'Diamond',
            self::Golden => 'Golden',
            self::Silver => 'Silver',
            self::Stone => 'Stone',
        };
    }

    /**
     * System level derived from the lead score.
     */
    public static function fromScore(int $score): self
    {
        return match (true) {
            $score >= 90 => self::Diamond,
            $score >= 75 => self::Golden,
            $score >= 60 => self::Silver,
            default => self::Stone,
        };
    }
}
