<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Credit\CancelCreditAction;
use App\Actions\Credit\ConfirmCreditCustomerAction;
use App\Actions\Credit\ConsumeCreditAction;
use App\Actions\Credit\CreateCreditAction;
use App\Actions\Credit\UploadCreditDocumentAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Credit\ConfirmCreditCustomerRequest;
use App\Http\Requests\Credit\StoreCreditRequest;
use App\Http\Requests\Credit\UploadCreditDocumentRequest;
use App\Http\Resources\CreditResource;
use App\Models\Credit;
use App\Models\Invoice;
use App\Support\ApiResponse;
use App\Support\SaleAccess;
use Illuminate\Http\JsonResponse;

class SaleCreditController extends Controller
{
    public function show(Credit $credit): JsonResponse
    {
        $this->authorize('view', $credit);

        return ApiResponse::success([
            'credit' => new CreditResource($credit->load($this->relations())),
        ]);
    }

    public function store(StoreCreditRequest $request, Invoice $invoice): JsonResponse
    {
        abort_unless(SaleAccess::canCreateCredit(auth('admin-api')->user(), $invoice), 403);

        $credit = (new CreateCreditAction)->execute(
            $invoice,
            $request->validated(),
            auth('admin-api')->id(),
        );

        return ApiResponse::success([
            'credit' => new CreditResource($credit->load($this->relations())),
        ]);
    }

    public function confirmCustomer(ConfirmCreditCustomerRequest $request, Credit $credit): JsonResponse
    {
        $this->authorize('manage', $credit);

        $credit = (new ConfirmCreditCustomerAction)->execute($credit, $request->validated());

        return ApiResponse::success([
            'credit' => new CreditResource($credit->load($this->relations())),
        ]);
    }

    public function uploadDocument(UploadCreditDocumentRequest $request, Credit $credit): JsonResponse
    {
        $this->authorize('manage', $credit);

        $credit = (new UploadCreditDocumentAction)->execute(
            $credit,
            (int) $request->validated()['signed_media_id'],
        );

        return ApiResponse::success([
            'credit' => new CreditResource($credit->load($this->relations())),
        ]);
    }

    public function consume(Credit $credit): JsonResponse
    {
        $this->authorize('manage', $credit);

        $credit = (new ConsumeCreditAction)->execute($credit, auth('admin-api')->id());

        return ApiResponse::success([
            'credit' => new CreditResource($credit->load($this->relations())),
        ]);
    }

    public function cancel(Credit $credit): JsonResponse
    {
        $this->authorize('manage', $credit);

        $credit = (new CancelCreditAction)->execute($credit, auth('admin-api')->id());

        return ApiResponse::success([
            'credit' => new CreditResource($credit->load($this->relations())),
        ]);
    }

    protected function relations(): array
    {
        return [
            'invoice.customer',
            'signedMedia',
            'requester',
            'approver',
            'rejector',
            'rejectionReason',
            'payment',
        ];
    }
}
