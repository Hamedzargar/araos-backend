<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Design\CreateDesignSnapshotAction;
use App\Actions\Design\SyncDesignProjectAction;
use App\Actions\Media\AttachMediaAction;
use App\Enums\DesignProjectStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Design\AssignDesignRequest;
use App\Http\Requests\Design\UpdateDesignFinalBriefRequest;
use App\Http\Requests\Design\UpdateDesignItemRequest;
use App\Http\Resources\DesignProjectListResource;
use App\Http\Resources\DesignProjectResource;
use App\Models\Admin;
use App\Models\DesignProject;
use App\Models\InvoiceItemComponent;
use App\Support\ApiResponse;
use App\Support\NotificationCatalog;
use App\Support\Notifier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * Design operations: one project per invoice item, with its component rows
 * (BOM / branding / custom print / cloud) and the final brief.
 */
class DesignProjectController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', DesignProject::class);

        $projects = DesignProject::query()
            ->with(['invoiceItem.bundle', 'invoiceItem.invoice.customer'])
            ->withCount([
                'items',
                'items as pending_action_items_count' => fn ($q) => $q->needsDesignAction()->whereNull('approved_at'),
                'finalBrief as brief_approved_count' => fn ($q) => $q->whereNotNull('approved_at'),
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

        return ApiResponse::success(
            DesignProjectListResource::collection($projects),
            array_merge(ApiResponse::paginationMeta($projects), ['metrics' => $metrics]),
        );
    }

    public function show(DesignProject $project): JsonResponse
    {
        $this->authorize('view', $project);

        return ApiResponse::success(['project' => new DesignProjectResource($this->loadProject($project))]);
    }

    public function updateItem(UpdateDesignItemRequest $request, DesignProject $project, InvoiceItemComponent $item): JsonResponse
    {
        abort_unless($item->invoice_item_id === $project->invoice_item_id, 404);
        $this->authorize('update', [$project, $item]);

        $data = $request->validated();
        $approved = (bool) ($data['approved'] ?? false);

        $oldControlStatus = $item->design_control_status?->value;
        $oldSubstitutedProductId = $item->substituted_product_id;

        // Resolve (and validate) the file replacement mapping before mutating,
        // so an invalid mapping does not leave a partial update.
        $designFiles = $this->prepareDesignFiles($item, $data);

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
            // Design review clears any prior supplier rejection so the supplier
            // re-reviews the updated row.
            'rejection_reason_id' => $approved ? null : $item->rejection_reason_id,
            'rejection_reason_title' => $approved ? null : $item->rejection_reason_title,
            'rejection_notes' => $approved ? null : $item->rejection_notes,
            'rejection_context' => $approved ? null : $item->rejection_context,
            'supplier_design_approved' => $approved ? null : $item->supplier_design_approved,
        ]);

        if ($designFiles !== null) {
            $this->applyDesignFiles($item, $designFiles);
        }

        $newControlStatus = $item->design_control_status?->value;
        $newSubstitutedProductId = $item->substituted_product_id;

        if ($newControlStatus !== $oldControlStatus
            || $newSubstitutedProductId !== $oldSubstitutedProductId) {
            $project->finalBrief()->update(['approved_at' => null]);
        }

        (new SyncDesignProjectAction)->execute($project);
        (new CreateDesignSnapshotAction)->execute($project->invoiceItem, auth('admin-api')->id());

        if ($approved) {
            $this->notifyDesignReviewed($project, true);
        }

        return ApiResponse::success(['project' => new DesignProjectResource($this->loadProject($project))]);
    }

    public function approvePart(DesignProject $project, string $part): JsonResponse
    {
        abort_unless(in_array($part, DesignProject::PARTS, true), 404);
        $this->authorize('approvePart', [$project, $part]);

        if ($part === 'final_brief') {
            $brief = $project->finalBrief()->firstOrCreate([]);
            $brief->update(['approved_at' => $brief->approved_at ?? now()]);
        } elseif ($project->isRowPart($part)) {
            $project->load('items');

            foreach ($project->componentsForPart($part) as $component) {
                $component->update([
                    'approved_at' => $component->approved_at ?? now(),
                    'rejection_reason_id' => null,
                    'rejection_reason_title' => null,
                    'rejection_notes' => null,
                    'rejection_context' => null,
                    'supplier_design_approved' => null,
                ]);
            }
        }

        (new SyncDesignProjectAction)->execute($project);
        (new CreateDesignSnapshotAction)->execute($project->invoiceItem, auth('admin-api')->id());

        $this->notifyDesignReviewed($project, true);

        return ApiResponse::success(['project' => new DesignProjectResource($this->loadProject($project))]);
    }

    public function updateFinalBrief(UpdateDesignFinalBriefRequest $request, DesignProject $project): JsonResponse
    {
        $data = $request->validated();

        $brief = $project->finalBrief()->firstOrCreate([]);
        $this->authorize('update', [$project, $brief]);

        $brief->update([
            'notes' => $data['notes'] ?? $brief->notes,
            'approved_at' => ($data['approved'] ?? false) ? ($brief->approved_at ?? now()) : null,
        ]);

        if (! empty($data['media_ids'])) {
            (new AttachMediaAction)->execute($brief, 'design', $data['media_ids']);
        }

        (new SyncDesignProjectAction)->execute($project);
        (new CreateDesignSnapshotAction)->execute($project->invoiceItem, auth('admin-api')->id());

        if ($data['approved'] ?? false) {
            $this->notifyDesignReviewed($project, true);
        }

        return ApiResponse::success(['project' => new DesignProjectResource($this->loadProject($project))]);
    }

    public function takeItem(DesignProject $project, InvoiceItemComponent $item): JsonResponse
    {
        abort_unless($item->invoice_item_id === $project->invoice_item_id, 404);
        $this->authorize('take', [$project, $item]);

        $item->update(['assigned_admin_id' => auth('admin-api')->id()]);

        return ApiResponse::success(['project' => new DesignProjectResource($this->loadProject($project))]);
    }

    public function takeFinalBrief(DesignProject $project): JsonResponse
    {
        $brief = $project->finalBrief()->firstOrCreate([]);
        $this->authorize('take', [$project, $brief]);

        $brief->update(['assigned_admin_id' => auth('admin-api')->id()]);

        return ApiResponse::success(['project' => new DesignProjectResource($this->loadProject($project))]);
    }

    public function assignItem(AssignDesignRequest $request, DesignProject $project, InvoiceItemComponent $item): JsonResponse
    {
        abort_unless($item->invoice_item_id === $project->invoice_item_id, 404);
        $this->authorize('assign', [$project, $item]);

        $assignedAdminId = $request->validated()['assigned_admin_id'] ?? null;
        $item->update(['assigned_admin_id' => $assignedAdminId]);

        $this->notifyDesignAssigned($project, $assignedAdminId);

        return ApiResponse::success(['project' => new DesignProjectResource($this->loadProject($project))]);
    }

    public function assignFinalBrief(AssignDesignRequest $request, DesignProject $project): JsonResponse
    {
        $brief = $project->finalBrief()->firstOrCreate([]);
        $this->authorize('assign', [$project, $brief]);

        $assignedAdminId = $request->validated()['assigned_admin_id'] ?? null;
        $brief->update(['assigned_admin_id' => $assignedAdminId]);

        $this->notifyDesignAssigned($project, $assignedAdminId);

        return ApiResponse::success(['project' => new DesignProjectResource($this->loadProject($project))]);
    }

    private function notifyDesignReviewed(DesignProject $project, bool $approved, ?string $reason = null): void
    {
        $actor = Notifier::actor();

        Notifier::toAdmins(
            Notifier::withPermission(
                'design-projects.view',
                'design-projects.manage',
                'design-projects.manage.own',
            ),
            NotificationCatalog::designReviewed($project, $approved, $reason, $actor),
            $actor,
        );
    }

    private function notifyDesignAssigned(DesignProject $project, ?int $assignedAdminId): void
    {
        if ($assignedAdminId === null) {
            return;
        }

        $assignee = Admin::find($assignedAdminId);

        if ($assignee === null) {
            return;
        }

        $actor = Notifier::actor();

        Notifier::toAdmin(
            $assignee,
            NotificationCatalog::designProjectAssigned($project, $assignee, $actor),
            $actor,
        );
    }

    public function file(DesignProject $project, Media $media): Response
    {
        $this->authorize('view', $project);

        $belongs = $project->items()->whereHas('media', fn ($q) => $q->whereKey($media->id))->exists()
            || $project->finalBrief()->whereHas('media', fn ($q) => $q->whereKey($media->id))->exists();

        abort_unless($belongs, 404);

        return response()->file($media->getPath());
    }

    /**
     * Resolve (and validate) the row's design-file replacement mapping.
     *
     * Accepts either an explicit `files[]` mapping (preferred) or the legacy
     * ordered `media_ids[]` (1:1 with `snapshots.files[]`). Returns null when no
     * files were sent.
     *
     * @param  array<string, mixed>  $data
     * @return array{media_ids: array<int, int>, mapping: array<int, array{snapshot_file_id: int, media_id: int}>}|null
     */
    protected function prepareDesignFiles(InvoiceItemComponent $item, array $data): ?array
    {
        $snapshotFileIds = $this->snapshotFileIds($item);

        if (! empty($data['files'])) {
            $mapping = $this->resolveFileMapping($data['files'], $snapshotFileIds);

            return ['media_ids' => array_column($mapping, 'media_id'), 'mapping' => $mapping];
        }

        if (! empty($data['media_ids'])) {
            $mediaIds = array_map('intval', array_values($data['media_ids']));
            $mapping = [];

            foreach ($mediaIds as $index => $mediaId) {
                if (array_key_exists($index, $snapshotFileIds)) {
                    $mapping[] = ['snapshot_file_id' => $snapshotFileIds[$index], 'media_id' => $mediaId];
                }
            }

            return ['media_ids' => $mediaIds, 'mapping' => $mapping];
        }

        return null;
    }

    /**
     * Attach the design media and persist which frozen product file
     * (`snapshots.files[].id`) each uploaded media replaces.
     *
     * @param  array{media_ids: array<int, int>, mapping: array<int, array{snapshot_file_id: int, media_id: int}>}  $designFiles
     */
    protected function applyDesignFiles(InvoiceItemComponent $item, array $designFiles): void
    {
        (new AttachMediaAction)->execute($item, 'design', $designFiles['media_ids']);

        $byMedia = collect($designFiles['mapping'])->keyBy('media_id');

        foreach ($item->getMedia('design') as $media) {
            $mapped = $byMedia->get($media->getKey());
            $snapshotFileId = $mapped['snapshot_file_id'] ?? null;

            if ($snapshotFileId === null) {
                $media->forgetCustomProperty('snapshot_file_id');
            } else {
                $media->setCustomProperty('snapshot_file_id', $snapshotFileId);
            }

            $media->save();
        }
    }

    /**
     * Validate and normalise the explicit file replacement mapping.
     *
     * @param  array<int, array{snapshot_file_id: int|string, media_id: int|string}>  $rows
     * @param  array<int, int>  $snapshotFileIds
     * @return array<int, array{snapshot_file_id: int, media_id: int}>
     */
    protected function resolveFileMapping(array $rows, array $snapshotFileIds): array
    {
        $mapping = [];
        $seenSnapshot = [];
        $seenMedia = [];

        foreach (array_values($rows) as $index => $row) {
            $snapshotFileId = (int) $row['snapshot_file_id'];
            $mediaId = (int) $row['media_id'];

            if (! in_array($snapshotFileId, $snapshotFileIds, true)) {
                throw ValidationException::withMessages([
                    "files.{$index}.snapshot_file_id" => 'The selected snapshot file is not part of this row.',
                ]);
            }

            if (isset($seenSnapshot[$snapshotFileId])) {
                throw ValidationException::withMessages([
                    "files.{$index}.snapshot_file_id" => 'Each product file can be replaced only once.',
                ]);
            }

            if (isset($seenMedia[$mediaId])) {
                throw ValidationException::withMessages([
                    "files.{$index}.media_id" => 'Each media can replace only one product file.',
                ]);
            }

            $seenSnapshot[$snapshotFileId] = true;
            $seenMedia[$mediaId] = true;
            $mapping[] = ['snapshot_file_id' => $snapshotFileId, 'media_id' => $mediaId];
        }

        return $mapping;
    }

    /**
     * @return array<int, int>
     */
    protected function snapshotFileIds(InvoiceItemComponent $item): array
    {
        return collect($item->snapshots['files'] ?? [])
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->values()
            ->all();
    }

    protected function loadProject(DesignProject $project): DesignProject
    {
        return $project->load([
            'invoiceItem.bundle', 'invoiceItem.invoice.customer',
            'items.product.unitOfMeasure', 'items.substitutedProduct', 'items.bomItem.product', 'items.assignedAdmin', 'finalBrief.assignedAdmin',
        ]);
    }
}
