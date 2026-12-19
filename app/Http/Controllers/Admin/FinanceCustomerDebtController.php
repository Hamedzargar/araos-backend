<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\FinanceCustomerDebtDetailResource;
use App\Http\Resources\FinanceCustomerDebtResource;
use App\Models\Customer;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class FinanceCustomerDebtController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $customers = Customer::query()
            ->whereHas('invoices')
            ->when($request->filled('search'), fn ($q) => $q->where(fn ($q) => $q
                ->where('legal_name', 'like', "%{$request->search}%")
                ->orWhere('trade_name', 'like', "%{$request->search}%")
                ->orWhere('national_id', 'like', "%{$request->search}%")))
            ->with([
                'wallet',
                'invoices.payments',
                'invoices.latestCancellationRequest',
            ])
            ->orderBy('legal_name')
            ->paginate($request->integer('per_page', 15));

        return FinanceCustomerDebtResource::collection($customers)->additional([
            'meta' => ApiResponse::paginationMeta($customers),
        ]);
    }

    public function show(Customer $customer): JsonResponse
    {
        $customer->load([
            'wallet',
            'invoices.payments',
            'invoices.latestCancellationRequest',
        ]);

        return ApiResponse::success([
            'customer' => new FinanceCustomerDebtDetailResource($customer),
        ]);
    }
}
