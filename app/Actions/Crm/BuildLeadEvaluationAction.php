<?php

namespace App\Actions\Crm;

use App\Models\Customer;
use App\Models\Lead;
use App\Models\LeadAssignment;

class BuildLeadEvaluationAction
{
    /**
     * Evaluation brief: the auto-created customer, similar existing customers
     * with their unit availability, and message rows for the evaluator.
     *
     * @return array<string, mixed>
     */
    public function execute(Lead $lead): array
    {
        $lead->loadMissing(['customer', 'customerUser.user', 'inputSource']);

        $newCustomer = $lead->customer;
        $phone = $lead->customerUser?->user?->phone_number;
        $email = $lead->customerUser?->user?->email;

        $similar = $this->similarCustomers($newCustomer, $phone, $email);
        $messages = $this->messages($similar);

        return [
            'lead' => [
                'id' => $lead->id,
                'trade_name' => $newCustomer?->trade_name,
                'contact_name' => $lead->contactName(),
                'phone' => $phone,
                'organizational_unit' => $lead->customerUser?->organizational_unit?->value,
                'organizational_unit_label' => $lead->customerUser?->organizational_unit?->label(),
                'input_source' => $lead->inputSource ? [
                    'id' => $lead->inputSource->id,
                    'name' => $lead->inputSource->name,
                ] : null,
            ],
            'new_customer' => $newCustomer ? [
                'id' => $newCustomer->id,
                'legal_name' => $newCustomer->legal_name,
                'trade_name' => $newCustomer->trade_name,
                'is_active' => $newCustomer->is_active,
            ] : null,
            'similar_customers' => $similar,
            'messages' => $messages,
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    protected function similarCustomers(?Customer $newCustomer, ?string $phone, ?string $email): array
    {
        if (! $newCustomer) {
            return [];
        }

        $tokens = $this->tokens($newCustomer->trade_name, $newCustomer->legal_name);

        $query = Customer::query()
            ->where('id', '!=', $newCustomer->id)
            ->where(function ($q) use ($newCustomer, $tokens, $phone, $email) {
                foreach ($tokens as $token) {
                    $q->orWhere('trade_name', 'like', "%{$token}%")
                        ->orWhere('legal_name', 'like', "%{$token}%");
                }
                if ($newCustomer->national_id) {
                    $q->orWhere('national_id', $newCustomer->national_id);
                }
                if ($phone) {
                    $q->orWhereHas('customerUsers.user', fn ($u) => $u->where('phone_number', $phone));
                }
                if ($email) {
                    $q->orWhereHas('customerUsers.user', fn ($u) => $u->where('email', $email));
                }
            })
            ->with(['customerUsers.user'])
            ->limit(20)
            ->get();

        return $query->map(function (Customer $customer) use ($newCustomer, $tokens, $phone, $email) {
            $match = [];

            foreach ($tokens as $token) {
                if (mb_stripos((string) $customer->trade_name, $token) !== false) {
                    $match[] = 'trade_name';
                    break;
                }
            }
            foreach ($tokens as $token) {
                if (mb_stripos((string) $customer->legal_name, $token) !== false) {
                    $match[] = 'legal_name';
                    break;
                }
            }
            if ($newCustomer->national_id && $customer->national_id === $newCustomer->national_id) {
                $match[] = 'national_id';
            }
            if ($phone && $customer->customerUsers->contains(fn ($cu) => $cu->user?->phone_number === $phone)) {
                $match[] = 'phone';
            }
            if ($email && $customer->customerUsers->contains(fn ($cu) => $cu->user?->email === $email)) {
                $match[] = 'email';
            }

            $units = $customer->customerUsers
                ->pluck('organizational_unit')
                ->filter()
                ->unique(fn ($unit) => $unit->value)
                ->map(fn ($unit) => $this->unitStatus($customer, $unit->value, $unit->label()))
                ->values()
                ->all();

            return [
                'customer' => [
                    'id' => $customer->id,
                    'legal_name' => $customer->legal_name,
                    'trade_name' => $customer->trade_name,
                    'industry' => $customer->industry?->value,
                    'organization_size' => $customer->organization_size?->value,
                    'is_active' => $customer->is_active,
                ],
                'match' => array_values(array_unique($match)),
                'units' => $units,
                'leads_count' => $customer->leads()->count(),
                'last_lead_at' => optional($customer->leads()->latest('id')->first()?->created_at)->toDateTimeString(),
            ];
        })->values()->all();
    }

    /**
     * Meaningful words from the trade/legal name (length >= 2, common words removed).
     *
     * @return array<int, string>
     */
    protected function tokens(?string ...$values): array
    {
        $stop = ['شرکت', 'گروه', 'صنایع', 'تجارت', 'بازرگانی', 'تولیدی', 'سهامی', 'خاص', 'مسئولیت', 'محدود'];

        $tokens = [];

        foreach ($values as $value) {
            if (! $value) {
                continue;
            }

            foreach (preg_split('/\s+/u', trim($value)) as $word) {
                $word = trim($word);

                if (mb_strlen($word) >= 2 && ! in_array($word, $stop, true)) {
                    $tokens[] = $word;
                }
            }
        }

        return array_values(array_unique($tokens));
    }

    /**
     * @return array<string, mixed>
     */
    protected function unitStatus(Customer $customer, string $unit, string $label): array
    {
        $available = (new CheckUnitAvailabilityAction)->execute($customer->id, $unit);

        $active = LeadAssignment::query()
            ->where('customer_id', $customer->id)
            ->where('organization_unit', $unit)
            ->whereNull('released_at')
            ->with('admin')
            ->first();

        return [
            'organization_unit' => $unit,
            'organization_unit_label' => $label,
            'available' => $available,
            'reason' => $available ? null : ($active ? 'active_admin' : 'reserved'),
            'assigned_admin' => $active?->admin ? [
                'id' => $active->admin->id,
                'full_name' => trim($active->admin->first_name.' '.$active->admin->last_name),
            ] : null,
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $similar
     * @return array<int, array<string, mixed>>
     */
    protected function messages(array $similar): array
    {
        $messages = [];

        if ($similar === []) {
            $messages[] = [
                'code' => 'no_similar',
                'message' => 'مشتری مشابهی یافت نشد؛ می‌توانید مشتری جدید را نگه دارید یا از جستجوی مشتری، مشتری موجود را انتخاب کنید.',
            ];

            return $messages;
        }

        $messages[] = [
            'code' => 'similar_found',
            'message' => 'مشتری مشابه یافت شد؛ می‌توانید مشتری موجود را انتخاب کنید یا مشتری جدید را نگه دارید.',
        ];

        foreach ($similar as $row) {
            foreach ($row['units'] as $unit) {
                if (! $unit['available']) {
                    $messages[] = [
                        'code' => 'unit_unavailable',
                        'message' => "واحد «{$unit['organization_unit_label']}» این مشتری قابل تخصیص نیست.",
                        'customer_id' => $row['customer']['id'],
                        'organization_unit' => $unit['organization_unit'],
                        'reason' => $unit['reason'],
                    ];
                }
            }
        }

        return $messages;
    }
}
