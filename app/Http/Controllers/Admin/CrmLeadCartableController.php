<?php

namespace App\Http\Controllers\Admin;

use App\Enums\LeadStage;
use App\Http\Controllers\Controller;
use App\Http\Resources\LeadResource;
use App\Models\Admin;
use App\Models\Lead;
use App\Support\ApiResponse;
use App\Support\LeadAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CrmLeadCartableController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        abort_unless(LeadAccess::canAccessCrmLeadCartable($request->user()), 403);

        $sortBy = in_array($request->input('sort_by'), ['id', 'score', 'deadline', 'created_at'], true)
            ? $request->input('sort_by')
            : 'id';
        $sortDir = $request->input('sort_dir') === 'asc' ? 'asc' : 'desc';

        $user = $request->user();

        $query = $this->baseQuery($user)
            ->with([
                'customer', 'customerUser.user', 'inputSource', 'items.bundle',
                'crmSpecialist', 'admin', 'invoice', 'assignments' => fn ($q) => $q->orderByDesc('id'),
            ])
            ->when($request->filled('search'), fn ($q) => $q->where(fn ($q) => $q
                ->whereHas('customer', fn ($c) => $c
                    ->where('legal_name', 'like', "%{$request->search}%")
                    ->orWhere('trade_name', 'like', "%{$request->search}%"))
                ->orWhereHas('customerUser.user', fn ($u) => $u
                    ->where('first_name', 'like', "%{$request->search}%")
                    ->orWhere('last_name', 'like', "%{$request->search}%")
                    ->orWhere('phone_number', 'like', "%{$request->search}%"))))
            ->when(
                $request->filled('stage') && in_array($request->input('stage'), [
                    LeadStage::Lead->value,
                    LeadStage::Funnel21->value,
                    LeadStage::Funnel22->value,
                ], true),
                fn ($q) => $q->where('stage', $request->input('stage'))
            );

        if ($request->boolean('mine')) {
            $query->where(function (Builder $q) use ($user) {
                $q->where('admin_id', $user->id)
                    ->orWhere('crm_specialist_id', $user->id);
            });
        }

        $leads = $query
            ->orderBy($sortBy === 'deadline' ? 'id' : $sortBy, $sortDir)
            ->paginate($request->integer('per_page', 15));

        return ApiResponse::success(
            LeadResource::collection($leads),
            ApiResponse::paginationMeta($leads),
        );
    }

    public function stats(Request $request): JsonResponse
    {
        abort_unless(LeadAccess::canAccessCrmLeadCartable($request->user()), 403);

        $base = $this->baseQuery($request->user());

        return ApiResponse::success([
            'total' => (clone $base)->count(),
            'pending_evaluation' => (clone $base)->where('stage', LeadStage::Lead->value)->count(),
            'funnel_2_1' => (clone $base)->where('stage', LeadStage::Funnel21->value)->count(),
            'funnel_2_2' => (clone $base)->where('stage', LeadStage::Funnel22->value)->count(),
        ]);
    }

    protected function baseQuery(Admin $user): Builder
    {
        $canViewAll = LeadAccess::canViewAllCrmCartable($user);
        $canManageOwn = LeadAccess::canManageOwnCrmCartable($user);

        $query = Lead::query();

        if (! $canViewAll && ! $canManageOwn) {
            return $query->whereRaw('1 = 0');
        }

        return $query->where(function (Builder $q) use ($user, $canViewAll, $canManageOwn) {
            $q->where(function (Builder $referred) use ($user, $canViewAll, $canManageOwn) {
                $referred->whereIn('stage', [
                    LeadStage::Funnel21->value,
                    LeadStage::Funnel22->value,
                ])->whereNotNull('crm_referred_at');

                if (! $canViewAll && $canManageOwn) {
                    $referred->where('admin_id', $user->id);
                }
            })->orWhere(function (Builder $pending) use ($user, $canViewAll, $canManageOwn) {
                $pending->where('stage', LeadStage::Lead->value)
                    ->whereNotNull('crm_specialist_id');

                if (! $canViewAll && $canManageOwn) {
                    $pending->where('crm_specialist_id', $user->id);
                }
            });
        });
    }
}
