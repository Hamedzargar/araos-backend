<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Supplier\StoreSupplierBankAccountRequest;
use App\Http\Requests\Supplier\UpdateSupplierBankAccountRequest;
use App\Http\Resources\SupplierBankAccountResource;
use App\Models\Supplier;
use App\Models\SupplierBankAccount;
use App\Support\ApiResponse;
use App\Support\SupplierProfileCompleteness;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class SupplierBankAccountController extends Controller
{
    public function index(Supplier $supplier): AnonymousResourceCollection
    {
        $this->authorize('view', $supplier);

        return SupplierBankAccountResource::collection(
            $supplier->bankAccounts()->orderByDesc('is_default')->orderBy('id')->get(),
        );
    }

    public function store(StoreSupplierBankAccountRequest $request, Supplier $supplier): JsonResponse
    {
        $this->authorize('update', $supplier);

        $data = $request->validated();
        $isDefault = (bool) ($data['is_default'] ?? false) || $supplier->bankAccounts()->doesntExist();

        if ($isDefault) {
            $supplier->bankAccounts()->update(['is_default' => false]);
        }

        $account = $supplier->bankAccounts()->create([
            'bank_name' => $data['bank_name'],
            'account_holder' => $data['account_holder'],
            'account_number' => $data['account_number'],
            'card_number' => $data['card_number'],
            'sheba_number' => $data['sheba_number'],
            'is_default' => $isDefault,
        ]);

        (new SupplierProfileCompleteness)->sync($supplier);

        return ApiResponse::success(new SupplierBankAccountResource($account), [], 201);
    }

    public function update(UpdateSupplierBankAccountRequest $request, Supplier $supplier, SupplierBankAccount $account): JsonResponse
    {
        $this->authorize('update', $supplier);
        $this->assertBelongs($supplier, $account);

        $data = $request->validated();

        if (array_key_exists('is_default', $data) && $data['is_default']) {
            $supplier->bankAccounts()->whereKeyNot($account->id)->update(['is_default' => false]);
        }

        $account->update($data);

        if ($supplier->bankAccounts()->where('is_default', true)->doesntExist()) {
            $supplier->bankAccounts()->orderBy('id')->first()?->update(['is_default' => true]);
        }

        (new SupplierProfileCompleteness)->sync($supplier);

        return ApiResponse::success(new SupplierBankAccountResource($account->fresh()));
    }

    public function destroy(Supplier $supplier, SupplierBankAccount $account): JsonResponse
    {
        $this->authorize('update', $supplier);
        $this->assertBelongs($supplier, $account);

        $wasDefault = $account->is_default;
        $account->delete();

        if ($wasDefault) {
            $supplier->bankAccounts()->orderBy('id')->first()?->update(['is_default' => true]);
        }

        (new SupplierProfileCompleteness)->sync($supplier);

        return response()->json(null, 204);
    }

    private function assertBelongs(Supplier $supplier, SupplierBankAccount $account): void
    {
        abort_unless($account->supplier_id === $supplier->id, 404);
    }
}
