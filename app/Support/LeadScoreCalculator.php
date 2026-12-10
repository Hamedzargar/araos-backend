<?php

namespace App\Support;

use App\Models\Lead;

class LeadScoreCalculator
{
    /**
     * Score = Σ(coefficient × subgroup score) over the lead's qualification
     * criteria. Missing criteria contribute 0. Maximum score is 100.
     */
    protected const CRITERIA = [
        'industry' => [
            'coefficient' => 2,
            'weights' => [
                'banking_insurance_financial' => 10,
                'startup' => 9,
                'petrochemical_oil_gas_pharma' => 8,
                'industrial_manufacturing' => 7,
                'it_tech' => 6,
                'fmcg' => 5,
                'other' => 4,
            ],
        ],
        'organizational_unit' => [
            'coefficient' => 1,
            'weights' => [
                'marketing_pr' => 10,
                'marketing' => 10,
                'hr' => 9,
                'ceo' => 8,
                'ceo_office' => 8,
                'procurement_other' => 4,
                'procurement' => 4,
            ],
        ],
        'organizational_position' => [
            'coefficient' => 2,
            'weights' => [
                'manager' => 10,
                'senior_expert' => 8,
                'consultant' => 7,
                'expert' => 6,
                'referrer_other' => 3,
            ],
        ],
        'order_size' => [
            'coefficient' => 3,
            'weights' => [
                'large' => 10,
                'medium' => 7,
                'small' => 3,
            ],
        ],
        'purchase_intent' => [
            'coefficient' => 2,
            'weights' => [
                'approved_budget_defined_time' => 10,
                'approx_budget_defined_time' => 8,
                'definite_need_undefined_time' => 6,
                'research_comparison' => 3,
                'no_budget_curiosity' => 1,
            ],
        ],
    ];

    public function score(Lead $lead): int
    {
        $total = 0;

        foreach (self::CRITERIA as $field => $config) {
            $value = $this->value($lead, $field);
            $key = $value instanceof \BackedEnum ? $value->value : $value;

            if ($key !== null && isset($config['weights'][$key])) {
                $total += $config['coefficient'] * $config['weights'][$key];
            }
        }

        return $total;
    }

    /**
     * Customer-related criteria are read from the customer side; the rest are
     * lead-level qualification data.
     */
    protected function value(Lead $lead, string $field): mixed
    {
        return match ($field) {
            'industry' => $lead->customer?->industry,
            'organizational_unit', 'organizational_position' => $lead->customerUser?->{$field},
            default => $lead->{$field},
        };
    }
}
