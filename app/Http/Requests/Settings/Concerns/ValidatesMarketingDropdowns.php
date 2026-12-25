<?php

namespace App\Http\Requests\Settings\Concerns;

use App\Support\LeadOptions;
use Illuminate\Validation\Validator;

trait ValidatesMarketingDropdowns
{
    protected function validateMarketingDropdowns(
        Validator $validator,
        string $group,
        mixed $dropdowns,
        string $prefix,
    ): void {
        if ($group !== 'marketing' || ! is_array($dropdowns)) {
            return;
        }

        foreach ($dropdowns as $type => $config) {
            if (! is_array($config)) {
                continue;
            }

            $current = LeadOptions::typeConfig((string) $type);
            $allowsOther = (bool) ($config['allows_other'] ?? $current['allows_other']);
            $scored = (bool) ($config['scored'] ?? $current['scored']);
            $otherScore = array_key_exists('other_score', $config)
                ? $config['other_score']
                : $current['other_score'];

            if ($allowsOther && $scored && ($otherScore === null || $otherScore === '')) {
                $validator->errors()->add(
                    "{$prefix}.{$type}.other_score",
                    'امتیاز «سایر» برای لیست‌های بازشوی امتیازدهی‌شده الزامی است.',
                );
            }
        }
    }
}
