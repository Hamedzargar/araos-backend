<?php

namespace App\Support;

use App\Models\Lead;

class LeadScoreCalculator
{
    /**
     * Score = Σ(coefficient × option score) over the dropdown types marked as
     * scored in the `marketing.dropdowns` settings. Missing options contribute
     * 0. With the default coefficients/weights the maximum score is 100.
     */
    public function score(Lead $lead): int
    {
        $total = 0;

        foreach (LeadOptionDefaults::allTypes() as $type) {
            $config = LeadOptions::typeConfig($type);

            if (! $config['scored'] || $config['coefficient'] <= 0) {
                continue;
            }

            $optionScore = $this->optionScore($lead, $type);

            if ($optionScore !== null) {
                $total += $config['coefficient'] * $optionScore;
            }
        }

        return $total;
    }

    protected function optionScore(Lead $lead, string $type): ?int
    {
        $config = LeadOptions::typeConfig($type);
        $key = $this->optionKey($lead, $type);
        $otherValues = array_merge(
            $lead->customer?->other_values ?? [],
            $lead->other_values ?? [],
        );
        $isOther = $key === 'other' || filled($otherValues[$type] ?? null);

        if ($isOther) {
            return $config['other_score'] ?? 0;
        }

        return match ($type) {
            'industry' => LeadOptions::score($type, $lead->customer?->industry),
            'organizational_unit' => LeadOptions::score($type, $lead->customerUser?->organizational_unit),
            'organizational_position' => LeadOptions::score($type, $lead->customerUser?->organizational_position),
            'order_size' => LeadOptions::score($type, $lead->order_size),
            'purchase_intent' => LeadOptions::score($type, $lead->purchase_intent),
            'lead_type' => LeadOptions::score($type, $lead->lead_type),
            'interaction_type' => LeadOptions::score($type, $lead->interaction_type),
            'connection_type' => LeadOptions::score($type, $lead->connection_type),
            'input_source' => $lead->inputSource?->score,
            'lead_category' => $lead->leadCategory?->score,
            default => null,
        };
    }

    protected function optionKey(Lead $lead, string $type): ?string
    {
        return match ($type) {
            'industry' => $lead->customer?->industry,
            'organizational_unit' => $lead->customerUser?->organizational_unit,
            'organizational_position' => $lead->customerUser?->organizational_position,
            'order_size' => $lead->order_size,
            'purchase_intent' => $lead->purchase_intent,
            'lead_type' => $lead->lead_type,
            'interaction_type' => $lead->interaction_type,
            'connection_type' => $lead->connection_type,
            default => null,
        };
    }
}
