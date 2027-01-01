<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Lead\CreateLeadItemAction;
use App\Actions\Lead\ProceedLeadItemsAction;
use App\Actions\Lead\SyncLeadItemPriceInquiriesAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Lead\StoreLeadItemRequest;
use App\Http\Requests\Lead\UpdateLeadItemRequest;
use App\Http\Resources\LeadItemResource;
use App\Models\Lead;
use App\Models\LeadItem;
use App\Support\ApiResponse;
use App\Support\LeadAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LeadItemController extends Controller
{
    public function index(Request $request, Lead $lead): JsonResponse
    {
        $items = $lead->items()
            ->with(['product', 'bundle', 'components.product', 'dataEntryRequest.product', 'customPhoto'])
            ->when($request->filled('type'), fn ($q) => $q->where('type', $request->input('type')))
            ->orderBy('id')
            ->get();

        $summary = [
            'products' => $lead->items()->where('type', 'product')->count(),
            'bundles' => $lead->items()->where('type', 'bundle')->count(),
            'custom_products' => $lead->items()->where('type', 'custom_product')->count(),
            'pending_price' => $lead->items()->where('status', 'pending_price')->count(),
            // sady: تعداد آیتم‌های دارای قیمت تاییدشده
            'priced' => $lead->items()->where('status', 'priced')->count(),
            'awaiting_data_entry' => $lead->items()->where('status', 'awaiting_data_entry')->count(),
        ];

        return ApiResponse::success([
            'items' => LeadItemResource::collection($items),
            'summary' => $summary,
        ]);
    }

    public function show(Lead $lead, LeadItem $item): JsonResponse
    {
        abort_unless((int) $item->lead_id === (int) $lead->id, 404);

        $item->load(['product', 'bundle', 'components.product', 'dataEntryRequest.product', 'customPhoto']);

        return ApiResponse::success(['item' => new LeadItemResource($item)]);
    }

    public function store(StoreLeadItemRequest $request, Lead $lead): JsonResponse
    {
        LeadAccess::ensureSalesActionAllowed($lead);

        $item = (new CreateLeadItemAction)->execute($lead, $request->validated());

        return ApiResponse::success(['item' => new LeadItemResource($item)], [], 201);
    }

    public function update(UpdateLeadItemRequest $request, Lead $lead, LeadItem $item): JsonResponse
    {
        abort_unless((int) $item->lead_id === (int) $lead->id, 404);
        LeadAccess::ensureSalesActionAllowed($lead);

        // sady: آیتم استعلام‌شده قفل است و قابل تغییر نیست
        if ($item->status !== 'draft') {
            return ApiResponse::error('item_locked', 'این آیتم استعلام شده و قابل تغییر نیست.', [], 422);
        }

        $item->update($request->validated());

        return ApiResponse::success([
            'item' => new LeadItemResource($item->fresh(['components.product', 'product', 'bundle', 'customPhoto'])),
        ]);
    }

    public function destroy(Lead $lead, LeadItem $item): JsonResponse
    {
        abort_unless((int) $item->lead_id === (int) $lead->id, 404);
        LeadAccess::ensureSalesActionAllowed($lead);

        // sady: آیتم استعلام‌شده قفل است و قابل حذف نیست
        if ($item->status !== 'draft') {
            return ApiResponse::error('item_locked', 'این آیتم استعلام شده و قابل حذف نیست.', [], 422);
        }

        $item->delete();

        return ApiResponse::success(['message' => 'حذف شد']);
    }

    public function proceed(Lead $lead): JsonResponse
    {
        LeadAccess::ensureSalesActionAllowed($lead);

        $result = (new ProceedLeadItemsAction)->execute($lead, auth('admin-api')->id());

        return ApiResponse::success($result);
    }

    public function sync(Lead $lead, LeadItem $item): JsonResponse
    {
        abort_unless((int) $item->lead_id === (int) $lead->id, 404);
        LeadAccess::ensureSalesActionAllowed($lead);

        (new SyncLeadItemPriceInquiriesAction)->execute(
            $item->load('components.product', 'product'),
            auth('admin-api')->id(),
        );

        return ApiResponse::success([
            'item' => new LeadItemResource($item->fresh(['components.product', 'product', 'bundle', 'customPhoto'])),
        ]);
    }
}
