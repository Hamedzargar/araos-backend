<?php

namespace App\Support;

use App\Enums\Industry;
use App\Enums\InteractionType;
use App\Enums\LeadType;
use App\Enums\OrderSize;
use App\Enums\OrganizationalPosition;
use App\Enums\OrganizationalUnit;
use App\Enums\PreferredInteractionType;
use App\Enums\PurchaseIntent;

/**
 * Default option lists and per-dropdown settings for lead/marketing dropdowns.
 * Used to seed `lead_options` and as the catalog default for the `marketing`
 * settings group.
 */
class LeadOptionDefaults
{
    /** Dropdown types stored in `lead_options`. */
    public const TYPES = [
        'industry',
        'organizational_unit',
        'organizational_position',
        'order_size',
        'purchase_intent',
        'lead_type',
        'interaction_type',
        'connection_type',
    ];

    /** Dropdown types backed by their own tables. */
    public const TABLE_TYPES = [
        'input_source',
        'lead_category',
    ];

    /**
     * @return array<int, string>
     */
    public static function allTypes(): array
    {
        return array_merge(self::TYPES, self::TABLE_TYPES);
    }

    /**
     * Per-dropdown scoring/other configuration.
     *
     * `other_score` is used when the selected option is `other` (or an
     * `other_values` entry is present). Null falls back to the score of the
     * option with key `other`, then 0.
     *
     * @return array<string, array{scored: bool, coefficient: int, allows_other: bool, other_score: int|null}>
     */
    public static function types(): array
    {
        return [
            // sady: گزینه «سایر» برای صنعت حذف شد
            'industry' => ['scored' => true, 'coefficient' => 2, 'allows_other' => false, 'other_score' => 0],
            'organizational_unit' => ['scored' => true, 'coefficient' => 1, 'allows_other' => false, 'other_score' => null],
            'organizational_position' => ['scored' => true, 'coefficient' => 2, 'allows_other' => false, 'other_score' => null],
            'order_size' => ['scored' => true, 'coefficient' => 3, 'allows_other' => false, 'other_score' => null],
            'purchase_intent' => ['scored' => true, 'coefficient' => 2, 'allows_other' => false, 'other_score' => null],
            'lead_type' => ['scored' => false, 'coefficient' => 0, 'allows_other' => false, 'other_score' => null],
            'interaction_type' => ['scored' => false, 'coefficient' => 0, 'allows_other' => false, 'other_score' => null],
            'connection_type' => ['scored' => false, 'coefficient' => 0, 'allows_other' => false, 'other_score' => null],
            'input_source' => ['scored' => false, 'coefficient' => 0, 'allows_other' => false, 'other_score' => null],
            'lead_category' => ['scored' => false, 'coefficient' => 0, 'allows_other' => false, 'other_score' => null],
        ];
    }

    /**
     * Default options per type, preserving the current enum values and scoring
     * weights so existing data and scores do not change.
     *
     * @return array<string, array<int, array{key: string, label: string, score: int|null, sort_order: int}>>
     */
    public static function options(): array
    {
        return [
            'industry' => self::fromEnum(Industry::class, [
                'banking_insurance_financial' => 10,
                'startup' => 9,
                'petrochemical_oil_gas_pharma' => 8,
                'industrial_manufacturing' => 7,
                'it_tech' => 6,
                'fmcg' => 5,
            ], exclude: ['other']),
            'organizational_unit' => self::fromEnum(OrganizationalUnit::class, [
                'marketing' => 10,
                'hr' => 9,
                'ceo_office' => 8,
                'procurement' => 4,
            ]),
            'organizational_position' => self::fromEnum(OrganizationalPosition::class, [
                'manager' => 10,
                'senior_expert' => 8,
                'consultant' => 7,
                'expert' => 6,
                'referrer_other' => 3,
            ]),
            'order_size' => self::fromEnum(OrderSize::class, [
                'large' => 10,
                'medium' => 7,
                'small' => 3,
            ]),
            'purchase_intent' => self::fromEnum(PurchaseIntent::class, [
                'approved_budget_defined_time' => 10,
                'approx_budget_defined_time' => 8,
                'definite_need_undefined_time' => 6,
                'research_comparison' => 3,
                'no_budget_curiosity' => 1,
            ]),
            'lead_type' => self::fromEnum(LeadType::class),
            'interaction_type' => self::fromEnum(InteractionType::class),
            'connection_type' => self::fromEnum(PreferredInteractionType::class),
        ];
    }

    /**
     * @param  class-string  $enum
     * @param  array<string, int>  $scores
     * @param  array<int, string>  $exclude
     * @return array<int, array{key: string, label: string, score: int|null, sort_order: int}>
     */
    private static function fromEnum(string $enum, array $scores = [], array $exclude = []): array
    {
        $options = [];
        $order = 1;

        foreach ($enum::cases() as $case) {
            if (in_array($case->value, $exclude, true)) {
                continue;
            }

            $options[] = [
                'key' => $case->value,
                'label' => $case->label(),
                'score' => $scores[$case->value] ?? null,
                'sort_order' => $order++,
            ];
        }

        return $options;
    }
}
