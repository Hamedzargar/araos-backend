<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Design\CreateDesignSnapshotAction;
use App\Actions\Design\SyncDesignProjectAction;
use App\Actions\Media\AttachMediaAction;
use App\Enums\DesignProjectStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Design\UpdateDesignFinalBriefRequest;
use App\Http\Requests\Design\UpdateDesignItemRequest;
use App\Http\Resources\DesignProjectListResource;
use App\Http\Resources\DesignProjectResource;
use App\Models\DesignProject;
use App\Models\InvoiceItemComponent;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * Design operations: one project per invoice item, with its component rows
 * (BOM / branding / custom print / cloud) and the final brief.
 */
class DesignProjectController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $projects = DesignProject::query()
            ->with(['invoiceItem.bundle', 'invoiceItem.invoice.customer'])
            ->withCount([
                'items',
                'items as approved_items_count' => fn ($q) => $q->whereNotNull('approved_at'),
            ])
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->input('status')))
            ->when($request->filled('search'), fn ($q) => $q->whereHas(
                'invoiceItem.bundle',
                fn ($b) => $b->where('name', 'like', "%{$request->search}%"),
            ))
            ->orderByDesc('id')
            ->paginate($request->integer('per_page', 15));

        $metrics = [
            'total_incoming_projects' => DesignProject::where('status', DesignProjectStatus::Pending->value)->count(),
            'projects_in_design' => DesignProject::where('status', DesignProjectStatus::InProgress->value)->count(),
            'projects_due_soon' => DesignProject::query()
                ->where('status', '!=', DesignProjectStatus::Completed->value)
                ->whereHas('invoiceItem', fn ($q) => $q->whereBetween('delivery_date', [
                    now()->toDateString(),
                    now()->addDays(7)->toDateString(),
                ]))
                ->count(),
            'projects_completed_this_week' => DesignProject::query()
                ->where('status', DesignProjectStatus::Completed->value)
                ->whereBetween('approved_at', [now()->startOfWeek(), now()->endOfWeek()])
                ->count(),
        ];

        return DesignProjectListResource::collection($projects)->additional([
            'meta' => array_merge(ApiResponse::paginationMeta($projects), ['metrics' => $metrics]),
        ]);
    }

    public function show(DesignProject $project): JsonResponse
    {
        return ApiResponse::success(['project' => new DesignProjectResource($this->loadProject($project))]);
    }

    public function updateItem(UpdateDesignItemRequest $request, DesignProject $project, InvoiceItemComponent $item): JsonResponse
    {
        abort_unless($item->invoice_item_id === $project->invoice_item_id, 404);

        $data = $request->validated();
        $approved = (bool) ($data['approved'] ?? false);

        $item->update([
            'design_control_status' => $data['design_control_status'] ?? $item->design_control_status?->value,
            'substituted_product_id' => $data['substituted_product_id'] ?? $item->substituted_product_id,
            'width' => $data['width'] ?? $item->width,
            'height' => $data['height'] ?? $item->height,
            'box_dimensions' => $data['box_dimensions'] ?? $item->box_dimensions,
            'box_material' => $data['box_material'] ?? $item->box_material,
            'item_type' => $data['item_type'] ?? $item->item_type,
            'has_substituted_goods' => $data['has_substituted_goods'] ?? $item->has_substituted_goods,
            'substitution_reason' => $data['substitution_reason'] ?? $item->substitution_reason,
            'notes' => $data['notes'] ?? $item->notes,
            'approved_at' => $approved ? ($item->approved_at ?? now()) : null,
            // Design review clears the supplier-facing review flag and any prior
            // supplier rejection, so the supplier re-reviews the updated row.
            'design_review_needed' => $approved ? false : $item->design_review_needed,
            'rejection_reason_id' => $approved ? null : $item->rejection_reason_id,
            'rejection_notes' => $approved ? null : $item->rejection_notes,
            'rejection_context' => $approved ? null : $item->rejection_context,
            'supplier_design_approved' => $approved ? null : $item->supplier_design_approved,
        ]);

        if (! empty($data['media_ids'])) {
            (new AttachMediaAction)->execute($item, 'design', $data['media_ids']);
        }

        (new SyncDesignProjectAction)->execute($project);
        (new CreateDesignSnapshotAction)->execute($project->invoiceItem, auth('admin-api')->id());

        return ApiResponse::success(['project' => new DesignProjectResource($this->loadProject($project))]);
    }

    public function approvePart(DesignProject $project, string $part): JsonResponse
    {
        abort_unless(in_array($part, DesignProject::PARTS, true), 404);

        if ($part === 'final_brief') {
            $brief = $project->finalBrief()->firstOrCreate([]);
            $brief->update(['approved_at' => $brief->approved_at ?? now()]);
        } elseif ($project->isRowPart($part)) {
            $project->load('items');

            foreach ($project->componentsForPart($part) as $component) {
                $component->update([
                    'approved_at' => $component->approved_at ?? now(),
                    'design_review_needed' => false,
                    'rejection_reason_id' => null,
                    'rejection_notes' => null,
                    'rejection_context' => null,
                    'supplier_design_approved' => null,
                ]);
            }
        }

        (new SyncDesignProjectAction)->execute($project);
        (new CreateDesignSnapshotAction)->execute($project->invoiceItem, auth('admin-api')->id());

        return ApiResponse::success(['project' => new DesignProjectResource($this->loadProject($project))]);
    }

    public function updateFinalBrief(UpdateDesignFinalBriefRequest $request, DesignProject $project): JsonResponse
    {
        $data = $request->validated();

        $brief = $project->finalBrief()->firstOrCreate([]);

        $brief->update([
            'notes' => $data['notes'] ?? $brief->notes,
            'approved_at' => ($data['approved'] ?? false) ? ($brief->approved_at ?? now()) : null,
        ]);

        if (! empty($data['media_ids'])) {
            (new AttachMediaAction)->execute($brief, 'design', $data['media_ids']);
        }

        (new SyncDesignProjectAction)->execute($project);
        (new CreateDesignSnapshotAction)->execute($project->invoiceItem, auth('admin-api')->id());

        return ApiResponse::success(['project' => new DesignProjectResource($this->loadProject($project))]);
    }

    public function file(DesignProject $project, Media $media): Response
    {
        $belongs = $project->items()->whereHas('media', fn ($q) => $q->whereKey($media->id))->exists()
            || $project->finalBrief()->whereHas('media', fn ($q) => $q->whereKey($media->id))->exists();

        abort_unless($belongs, 404);

        return response()->file($media->getPath());
    }

    protected function loadProject(DesignProject $project): DesignProject
    {
        return $project->load([
            'invoiceItem.bundle', 'invoiceItem.invoice.customer',
            'items.product.unitOfMeasure', 'items.substitutedProduct', 'finalBrief',
        ]);
    }
}
