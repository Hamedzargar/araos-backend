<?php

namespace App\Enums;

use App\Support\LeadOptions;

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
     * System level derived from the lead score and the configured thresholds.
     */
    public static function fromScore(int $score): self
    {
        $thresholds = LeadOptions::levelThresholds();

        return match (true) {
            $score >= $thresholds['diamond'] => self::Diamond,
            $score >= $thresholds['golden'] => self::Golden,
            $score >= $thresholds['silver'] => self::Silver,
            default => self::Stone,
        };
    }
}
