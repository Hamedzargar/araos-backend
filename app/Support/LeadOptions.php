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
use App\Models\LeadOption;

/**
 * Runtime access to the admin-managed lead/marketing dropdown options.
 *
 * Options live in `lead_options`; per-dropdown scoring/other flags and lead
 * level thresholds live in the `marketing` settings group. Labels fall back to
 * the legacy enums when a key is not present in the table.
 */
class LeadOptions
{
    /**
     * @var array<string, array<string, array{label: string, score: int|null, is_active: bool, sort_order: int}>>|null
     */
    protected static ?array $cache = null;

    /**
     * @return array<string, array<string, array{label: string, score: int|null, is_active: bool, sort_order: int}>>
     */
    public static function all(): array
    {
        if (self::$cache !== null) {
            return self::$cache;
        }

        $cache = [];

        foreach (LeadOption::query()->orderBy('sort_order')->orderBy('id')->get() as $option) {
            $cache[$option->type][$option->key] = [
                'label' => $option->label,
                'score' => $option->score,
                'is_active' => (bool) $option->is_active,
                'sort_order' => (int) $option->sort_order,
            ];
        }

        return self::$cache = $cache;
    }

    public static function flush(): void
    {
        self::$cache = null;
    }

    /**
     * @return array<string, string>
     */
    public static function labels(string $type): array
    {
        $options = self::all()[$type] ?? [];

        return collect($options)->map(fn (array $option) => $option['label'])->all();
    }

    public static function label(string $type, ?string $key): ?string
    {
        if ($key === null) {
            return null;
        }

        $label = self::all()[$type][$key]['label'] ?? null;

        if ($label !== null) {
            return $label;
        }

        $enum = self::enumClass($type);

        if ($key === 'other' && self::allowsOther($type)) {
            return $enum !== null ? ($enum::tryFrom('other')?->label() ?? 'سایر') : 'سایر';
        }

        return $enum !== null ? $enum::tryFrom($key)?->label() : null;
    }

    public static function score(string $type, ?string $key): ?int
    {
        if ($key === null) {
            return null;
        }

        return self::all()[$type][$key]['score'] ?? null;
    }

    public static function isValid(string $type, string $key): bool
    {
        if ($key === 'other' && self::allowsOther($type)) {
            return true;
        }

        $options = self::all()[$type] ?? [];

        if ($options !== []) {
            return isset($options[$key]) && $options[$key]['is_active'];
        }

        $enum = self::enumClass($type);

        return $enum !== null && $enum::tryFrom($key) !== null;
    }

    /**
     * @return array{scored: bool, coefficient: int, allows_other: bool, other_score: int|null}
     */
    public static function typeConfig(string $type): array
    {
        $defaults = LeadOptionDefaults::types();
        $default = $defaults[$type] ?? ['scored' => false, 'coefficient' => 0, 'allows_other' => false, 'other_score' => null];

        $configured = self::settings()['dropdowns'][$type] ?? [];
        $otherScore = $configured['other_score'] ?? $default['other_score'];

        return [
            'scored' => (bool) ($configured['scored'] ?? $default['scored']),
            'coefficient' => (int) ($configured['coefficient'] ?? $default['coefficient']),
            // sady: گزینه «سایر» برای صنعت در هیچ فرمی مجاز نیست
            'allows_other' => $type === 'industry'
                ? false
                : (bool) ($configured['allows_other'] ?? $default['allows_other']),
            'other_score' => $otherScore !== null ? (int) $otherScore : null,
        ];
    }

    public static function allowsOther(string $type): bool
    {
        return self::typeConfig($type)['allows_other'];
    }

    /**
     * @return array{diamond: int, golden: int, silver: int}
     */
    public static function levelThresholds(): array
    {
        $defaults = ['diamond' => 90, 'golden' => 75, 'silver' => 60];
        $configured = self::settings()['lead_levels'] ?? [];

        return [
            'diamond' => (int) ($configured['diamond'] ?? $defaults['diamond']),
            'golden' => (int) ($configured['golden'] ?? $defaults['golden']),
            'silver' => (int) ($configured['silver'] ?? $defaults['silver']),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected static function settings(): array
    {
        $defaults = [
            'dropdowns' => LeadOptionDefaults::types(),
            'lead_levels' => ['diamond' => 90, 'golden' => 75, 'silver' => 60],
        ];

        $stored = app(AppSettings::class)->get('marketing.dropdowns');
        $levels = app(AppSettings::class)->get('marketing.lead_levels');

        return [
            'dropdowns' => is_array($stored) ? array_replace_recursive($defaults['dropdowns'], $stored) : $defaults['dropdowns'],
            'lead_levels' => is_array($levels) ? array_replace($defaults['lead_levels'], $levels) : $defaults['lead_levels'],
        ];
    }

    /**
     * @return class-string<\BackedEnum>|null
     */
    protected static function enumClass(string $type): ?string
    {
        return match ($type) {
            'industry' => Industry::class,
            'organizational_unit' => OrganizationalUnit::class,
            'organizational_position' => OrganizationalPosition::class,
            'order_size' => OrderSize::class,
            'purchase_intent' => PurchaseIntent::class,
            'lead_type' => LeadType::class,
            'interaction_type' => InteractionType::class,
            'connection_type' => PreferredInteractionType::class,
            default => null,
        };
    }
}
