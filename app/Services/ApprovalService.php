<?php

namespace App\Services;

use App\Contracts\Approvable;
use App\Enums\ApprovalRequestStatus;
use App\Enums\ApprovalRequestStepStatus;
use App\Models\ApprovalRequest;
use App\Models\Department;
use Illuminate\Support\Str;

/**
 * Orchestrates the approval workflow for approvable models.
 *
 * The step configuration is read from config/approvals.php for the model's
 * approval context. The origin department is derived from the context's
 * `department_slug` (auto-created when missing), so the client never sends
 * origin data. State transitions are recorded by the existing audit system
 * (ApprovalRequest/ApprovalRequestStep are audited models).
 */
class ApprovalService
{
    /**
     * Create the parent approval request plus one child step per configured
     * step for the given approvable model.
     *
     * @param  Approvable  $approvable  the model being submitted for approval
     * @param  array  $options  request_type, created_by, request_code
     * @return ApprovalRequest the created request with its steps loaded
     */
    public function createRequest(Approvable $approvable, array $options = []): ApprovalRequest
    {
        $context = $approvable->approvalContext();
        $config = config('approvals.'.$context, []);
        $steps = $config['steps'] ?? [];
        $departmentSlug = $config['department_slug'] ?? null;

        throw_if(empty($steps), "No approval steps configured for context '{$context}'.");

        $department = $departmentSlug ? $this->ensureDepartment($departmentSlug) : null;

        $request = ApprovalRequest::create([
            'approvable_type' => get_class($approvable),
            'approvable_id' => $approvable->getKey(),
            'request_code' => $options['request_code'] ?? $this->generateRequestCode($context),
            'context' => $context,
            'department_id' => $department?->id,
            'request_type' => $options['request_type'] ?? 'registration',
            'status' => ApprovalRequestStatus::Pending->value,
            'created_by' => $options['created_by'] ?? auth('admin-api')->user()?->id,
        ]);

        foreach ($steps as $step) {
            $request->steps()->create([
                'step_order' => $step['order'],
                'step_title' => $step['title'],
                'status' => ApprovalRequestStepStatus::Pending->value,
            ]);
        }

        return $request->load('steps');
    }

    /**
     * Reset the latest approval request for an approvable back to pending,
     * clearing every step decision so the changed record can be reviewed again.
     *
     * @return ?ApprovalRequest the reset request (with steps), or null when none exists
     */
    public function resetRequest(Approvable $approvable): ?ApprovalRequest
    {
        $request = ApprovalRequest::where('approvable_type', get_class($approvable))
            ->where('approvable_id', $approvable->getKey())
            ->orderByDesc('id')
            ->first();

        if (! $request) {
            return null;
        }

        $request->update([
            'status' => ApprovalRequestStatus::Pending->value,
        ]);

        $request->steps()->update([
            'status' => ApprovalRequestStepStatus::Pending->value,
            'rejection_reason_id' => null,
            'rejection_reason_title' => null,
            'rejection_notes' => null,
            'decided_by' => null,
        ]);

        return $request->load('steps');
    }

    /**
     * Resolve the origin department for a context, creating it when missing.
     */
    protected function ensureDepartment(string $slug): Department
    {
        return Department::firstOrCreate(['slug' => $slug], [
            'name' => $this->departmentName($slug),
            'is_active' => true,
        ]);
    }

    /**
     * Human-readable department name for an auto-created origin department.
     */
    protected function departmentName(string $slug): string
    {
        return match ($slug) {
            'supply' => 'تأمین',
            default => Str::title($slug),
        };
    }

    /**
     * Human-readable unique request identifier, e.g. SUPPLIER-20260921103045-Ab3xYz.
     */
    protected function generateRequestCode(string $context): string
    {
        return Str::upper($context).'-'.now()->format('YmdHis').'-'.Str::random(6);
    }
}
