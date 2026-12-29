<?php

namespace App\Actions\Crm;

use App\Models\Customer;
use App\Models\CustomerUnitNegotiator;
use App\Models\Lead;
use App\Models\LeadAssignment;
use App\Support\LeadAccess;
use App\Support\LeadOptions;
use App\Support\SaleAccess;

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

        $marketingSpecialist = (new ResolveLeadMarketingSpecialistAction)->execute($lead);
        $crmReferral = (new CheckCrmReferralEligibilityAction)->execute($lead);
        $crmOriginated = $lead->isCrmOriginated();
        $teamLeads = LeadAccess::teamLeadsQuery()
            ->orderBy('id')
            ->get()
            ->map(fn ($admin) => [
                'id' => $admin->id,
                'full_name' => trim($admin->first_name.' '.$admin->last_name),
            ])
            ->values()
            ->all();

        $unit = $lead->customerUser?->organizational_unit;
        $negotiator = ($newCustomer && $unit)
            ? $this->negotiatorFor((int) $newCustomer->id, $unit)
            : null;

        return [
            // sady: لید ثبت‌شده از سمت CRM است (بخش مارکتینگ در ارزیابی نمایش داده نمی‌شود)
            'crm_originated' => $crmOriginated,
            'marketing_specialist' => $marketingSpecialist ? [
                'id' => $marketingSpecialist->id,
                'full_name' => trim($marketingSpecialist->first_name.' '.$marketingSpecialist->last_name),
            ] : null,
            'negotiator' => $negotiator,
            'team_leads' => $teamLeads,
            'crm_referral' => $crmReferral,
            // sady: برای لیدهای ثبت‌شده از سمت CRM فقط ارجاع به کارتابل CRM مجاز است
            'available_actions' => $crmOriginated
                ? [
                    'assign_specialist' => false,
                    'team_lead' => false,
                    'random_pool' => false,
                    'crm_cartable' => (bool) $crmReferral['eligible'],
                ]
                : [
                    'assign_specialist' => $marketingSpecialist !== null,
                    'team_lead' => $marketingSpecialist === null && $teamLeads !== [],
                    'random_pool' => $marketingSpecialist === null,
                    'crm_cartable' => (bool) $crmReferral['eligible'],
                ],
            'lead' => [
                'id' => $lead->id,
                'trade_name' => $newCustomer?->trade_name,
                'contact_name' => $lead->contactName(),
                'phone' => $phone,
                'organizational_unit' => $lead->customerUser?->organizational_unit,
                'organizational_unit_label' => LeadOptions::label('organizational_unit', $lead->customerUser?->organizational_unit),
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
            ->with([
                'customerUsers.user',
                'assignments' => fn ($q) => $q->whereNull('released_at')->with('admin'),
                'unitNegotiators.admin',
                'unitCrmSpecialists.admin',
            ])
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
                ->unique()
                ->map(fn ($unit) => $this->unitStatus($customer, $unit, LeadOptions::label('organizational_unit', $unit) ?? $unit))
                ->values()
                ->all();

            $activeLead = $customer->leads()
                ->whereNotIn('stage', [
                    \App\Enums\LeadStage::ColdPool->value,
                    \App\Enums\LeadStage::DeathPool->value,
                    \App\Enums\LeadStage::Cancelled->value,
                    \App\Enums\LeadStage::Invoiced->value,
                ])
                ->latest('id')
                ->first();

            return [
                'customer' => [
                    'id' => $customer->id,
                    'legal_name' => $customer->legal_name,
                    'trade_name' => $customer->trade_name,
                    'industry' => $customer->industry,
                    'is_active' => $customer->is_active,
                ],
                'match' => array_values(array_unique($match)),
                'units' => $units,
                'active_staff' => $this->activeStaffFor($customer),
                'active_lead' => $activeLead ? [
                    'id' => $activeLead->id,
                    'stage' => $activeLead->stage?->value,
                    'stage_label' => $activeLead->stage?->label(),
                ] : null,
                'leads_count' => $customer->leads()->count(),
                'last_lead_at' => optional($customer->leads()->latest('id')->first()?->created_at)->toDateTimeString(),
            ];
        })->values()->all();
    }

    /**
     * sady: افراد فعال روی مشتری در سه نقش مارکتینگ/فروش/CRM برای هشدار لید مشابه.
     *
     * @return array<int, array{role: string, role_label: string, full_name: string}>
     */
    protected function activeStaffFor(Customer $customer): array
    {
        $roleLabels = [
            'prospector' => 'کارشناس مارکتینگ',
            'negotiator' => 'کارشناس فروش',
            'crm_specialist' => 'کارشناس CRM',
        ];

        $staff = [];

        $push = function (?object $admin, string $role) use (&$staff, $roleLabels) {
            if (! $admin) {
                return;
            }

            $name = trim(($admin->first_name ?? '').' '.($admin->last_name ?? ''));

            if ($name === '') {
                $name = $admin->email ?? '';
            }

            if ($name === '') {
                return;
            }

            $key = $role.'|'.$name;
            $staff[$key] = [
                'role' => $role,
                'role_label' => $roleLabels[$role] ?? $role,
                'full_name' => $name,
            ];
        };

        foreach ($customer->assignments as $assignment) {
            if (in_array($assignment->role, ['prospector', 'negotiator', 'crm_specialist'], true)) {
                $push($assignment->admin, $assignment->role);
            }
        }

        foreach ($customer->unitNegotiators as $binding) {
            $push($binding->admin, 'negotiator');
        }

        foreach ($customer->unitCrmSpecialists as $binding) {
            $push($binding->admin, 'crm_specialist');
        }

        return array_values($staff);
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
            'negotiator' => $this->negotiatorFor($customer->id, $unit),
        ];
    }

    /**
     * @return array{id: int, full_name: string}|null
     */
    protected function negotiatorFor(int $customerId, string $unit): ?array
    {
        $binding = CustomerUnitNegotiator::query()
            ->where('customer_id', $customerId)
            ->where('organization_unit', $unit)
            ->with('admin')
            ->first();

        if (! $binding?->admin || ! SaleAccess::isAssignableNegotiator($binding->admin)) {
            return null;
        }

        return [
            'id' => $binding->admin->id,
            'full_name' => trim($binding->admin->first_name.' '.$binding->admin->last_name),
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

        // sady: هشدار اطلاع‌رسانی برای شرکت‌های مشابه دارای کارشناس فعال یا لید در جریان
        foreach ($similar as $row) {
            $staff = $row['active_staff'] ?? [];
            $activeLead = $row['active_lead'] ?? null;

            if ($staff === [] && ! $activeLead) {
                continue;
            }

            $name = $row['customer']['trade_name'] ?? $row['customer']['legal_name'] ?? '—';

            if ($staff !== []) {
                $staffText = collect($staff)
                    ->map(fn ($person) => "«{$person['full_name']}» ({$person['role_label']})")
                    ->implode(' و ');

                $message = "لید/شرکت مشابه «{$name}» وجود دارد و {$staffText} روی آن کار می‌کند.";
            } else {
                $stageLabel = $activeLead['stage_label'] ?? $activeLead['stage'] ?? '—';
                $message = "لید/شرکت مشابه «{$name}» وجود دارد؛ لید آن در مرحله «{$stageLabel}» است و هنوز کارشناس تخصیص نیافته است.";
            }

            $messages[] = [
                'code' => 'similar_lead_active',
                'message' => $message,
                'customer_id' => $row['customer']['id'] ?? null,
            ];
        }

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
