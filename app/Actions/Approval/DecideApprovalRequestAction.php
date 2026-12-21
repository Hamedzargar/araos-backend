<?php

namespace App\Actions\Approval;

use App\Enums\ApprovalRequestStatus;
use App\Enums\ApprovalRequestStepStatus;
use App\Models\ApprovalRequest;
use App\Models\RejectionReason;
use App\Models\Supplier;
use App\Rules\SupplyAdminMatchesPrinted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class DecideApprovalRequestAction
{
    /**
     * Apply one or more step decisions to an approval request.
     *
     * The request is only marked approved when every step is approved; if any
     * step is rejected the whole request is rejected. Undecided steps keep the
     * request pending.
     *
     * @param  array<int, array{step_id:int, action:string, rejection_reason_id?:int|null, rejection_notes?:string|null}>  $decisions
     */
    public function execute(ApprovalRequest $request, array $decisions, ?int $assignedAdminId = null): ApprovalRequest
    {
        return DB::transaction(function () use ($request, $decisions, $assignedAdminId) {
            throw_if($request->status !== ApprovalRequestStatus::Pending, 'این درخواست دیگر قابل تصمیم نیست.');

            $approvable = $request->approvable;

            if ($approvable instanceof Supplier) {
                if ($assignedAdminId !== null) {
                    $validator = Validator::make(
                        ['assigned_admin_id' => $assignedAdminId],
                        ['assigned_admin_id' => [
                            'required',
                            'integer',
                            'exists:admins,id',
                            new SupplyAdminMatchesPrinted((bool) $approvable->is_printed_only),
                        ]],
                    );

                    if ($validator->fails()) {
                        throw new ValidationException($validator);
                    }

                    $approvable->update(['assigned_admin_id' => $assignedAdminId]);
                    $approvable->refresh();
                }

                if (! $approvable->assigned_admin_id) {
                    throw ValidationException::withMessages([
                        'assigned_admin_id' => 'انتخاب مسئول تامین‌کننده قبل از بررسی الزامی است.',
                    ]);
                }
            }

            $request->load('steps');

            $stepsById = $request->steps->keyBy('id');
            $decidedBy = auth('admin-api')->user()?->id;

            foreach ($decisions as $decision) {
                $step = $stepsById[$decision['step_id']] ?? null;

                throw_if(! $step, 'مرحله یافت نشد.');

                if ($decision['action'] === 'approve') {
                    $step->update([
                        'status' => ApprovalRequestStepStatus::Approved->value,
                        'decided_by' => $decidedBy,
                    ]);
                } else {
                    $reason = $decision['rejection_reason_id'] ? RejectionReason::findOrFail($decision['rejection_reason_id']) : null;

                    $step->update([
                        'status' => ApprovalRequestStepStatus::Rejected->value,
                        'rejection_reason_id' => $reason?->id,
                        'rejection_reason_title' => $reason?->title,
                        'rejection_notes' => $decision['rejection_notes'] ?? null,
                        'decided_by' => $decidedBy,
                    ]);
                }
            }

            $hasRejected = $request->steps->contains(fn ($step) => $step->status === ApprovalRequestStepStatus::Rejected);
            $allApproved = $request->steps->every(fn ($step) => $step->status === ApprovalRequestStepStatus::Approved);

            $approvable = $request->approvable;

            if ($hasRejected) {
                $rejectedStep = $request->steps->firstWhere('status', ApprovalRequestStepStatus::Rejected->value);

                $request->update([
                    'status' => ApprovalRequestStatus::Rejected->value,
                ]);

                $approvable?->onRejected($rejectedStep?->rejection_reason_title ?? '');
            } elseif ($allApproved) {
                $request->update([
                    'status' => ApprovalRequestStatus::Approved->value,
                ]);

                $approvable?->onApproved();
            }

            $request->load(['department', 'steps', 'approvable']);

            if ($request->approvable instanceof Supplier) {
                $request->approvable->load('assignedAdmin');
            }

            return $request;
        });
    }
}
