<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\LeadOption\StoreLeadOptionRequest;
use App\Http\Requests\LeadOption\UpdateLeadOptionRequest;
use App\Http\Resources\LeadOptionResource;
use App\Rules\BooleanInput;
use App\Models\Customer;
use App\Models\CustomerUser;
use App\Models\Lead;
use App\Models\LeadOption;
use App\Models\SalesMeeting;
use App\Support\ApiResponse;
use App\Support\LeadOptionDefaults;
use App\Support\LeadOptions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class LeadOptionController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'type' => ['nullable', 'string', 'in:'.implode(',', LeadOptionDefaults::TYPES)],
            'is_active' => ['nullable', new BooleanInput],
            'search' => ['nullable', 'string', 'max:255'],
        ]);

        $options = LeadOption::query()
            ->when(isset($data['type']), fn ($q) => $q->where('type', $data['type']))
            ->when(isset($data['is_active']), fn ($q) => $q->where('is_active', $request->boolean('is_active')))
            ->when(isset($data['search']), fn ($q) => $q->where(function ($q) use ($data) {
                $q->where('label', 'like', "%{$data['search']}%")
                    ->orWhere('key', 'like', "%{$data['search']}%");
            }))
            ->orderBy('type')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        return ApiResponse::success(LeadOptionResource::collection($options));
    }

    public function types(): JsonResponse
    {
        $types = [];

        foreach (LeadOptionDefaults::allTypes() as $type) {
            $config = LeadOptions::typeConfig($type);

            $types[] = [
                'type' => $type,
                'scored' => $config['scored'],
                'coefficient' => $config['coefficient'],
                'allows_other' => $config['allows_other'],
                'other_score' => $config['other_score'],
                'options_count' => LeadOption::query()->where('type', $type)->count(),
            ];
        }

        return ApiResponse::success(['types' => $types]);
    }

    public function store(StoreLeadOptionRequest $request): JsonResponse
    {
        $data = $request->validated();
        $type = $data['type'];

        $option = LeadOption::create([
            'type' => $type,
            'key' => $data['key'] ?? $this->generateKey($type, $data['label']),
            'label' => $data['label'],
            'is_active' => $data['is_active'] ?? true,
            'sort_order' => $data['sort_order'] ?? 0,
            'score' => $data['score'] ?? null,
        ]);

        return ApiResponse::success(['lead_option' => new LeadOptionResource($option)], [], 201);
    }

    public function update(UpdateLeadOptionRequest $request, LeadOption $leadOption): JsonResponse
    {
        $leadOption->update($request->validated());

        return ApiResponse::success(['lead_option' => new LeadOptionResource($leadOption->fresh())]);
    }

    public function destroy(LeadOption $leadOption): JsonResponse
    {
        $usage = $this->usage($leadOption);

        if (array_sum($usage) > 0) {
            return ApiResponse::error('resource_in_use', 'Lead option is in use.', [
                'usage' => $usage,
            ], 409);
        }

        $leadOption->delete();

        return response()->json(null, 204);
    }

    protected function generateKey(string $type, string $label): string
    {
        $base = Str::slug($label, '_') ?: 'option';
        $key = $base;
        $suffix = 2;

        while (LeadOption::query()->where('type', $type)->where('key', $key)->exists()) {
            $key = "{$base}_{$suffix}";
            $suffix++;
        }

        return $key;
    }

    /**
     * @return array<string, int>
     */
    protected function usage(LeadOption $option): array
    {
        $key = $option->key;

        return match ($option->type) {
            'industry' => [
                'customers' => Customer::query()
                    ->where('industry', $key)
                    ->orWhere('other_industry', $key)
                    ->count(),
            ],
            'organizational_unit' => [
                'customer_users' => CustomerUser::query()->where('organizational_unit', $key)->count(),
            ],
            'organizational_position' => [
                'customer_users' => CustomerUser::query()->where('organizational_position', $key)->count(),
            ],
            'order_size' => [
                'leads' => Lead::query()->where('order_size', $key)->count(),
            ],
            'purchase_intent' => [
                'leads' => Lead::query()->where('purchase_intent', $key)->count(),
            ],
            'lead_type' => [
                'leads' => Lead::query()->where('lead_type', $key)->count(),
            ],
            'interaction_type' => [
                'leads' => Lead::query()->where('interaction_type', $key)->count(),
            ],
            'connection_type' => [
                'leads' => Lead::query()->where('connection_type', $key)->count(),
                'sales_meetings' => SalesMeeting::query()->where('route', $key)->count(),
            ],
            default => [],
        };
    }
}
