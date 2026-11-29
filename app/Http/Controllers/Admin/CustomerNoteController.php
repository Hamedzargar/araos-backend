<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Customer\StoreCustomerNoteRequest;
use App\Http\Requests\Customer\UpdateCustomerNoteRequest;
use App\Http\Resources\CustomerNoteResource;
use App\Models\Customer;
use App\Models\CustomerNote;
use App\Support\ApiResponse;
use App\Support\CustomerNotesFeed;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class CustomerNoteController extends Controller
{
    public function index(Request $request, Customer $customer): JsonResponse
    {
        $request->validate([
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $notes = CustomerNotesFeed::paginate(
            $customer,
            $request->integer('per_page', 15),
            max($request->integer('page', 1), 1)
        );

        return ApiResponse::success($notes->items(), ApiResponse::paginationMeta($notes));
    }

    public function store(StoreCustomerNoteRequest $request, Customer $customer): JsonResponse
    {
        $note = $customer->notes()->create([
            'body' => $request->validated('body'),
            'created_by' => $request->user()->id,
        ]);

        $note->load('author');

        return ApiResponse::success(new CustomerNoteResource($note), [], 201);
    }

    public function update(UpdateCustomerNoteRequest $request, Customer $customer, CustomerNote $note): JsonResponse
    {
        $this->ensureOwned($customer, $note);

        $note->update(['body' => $request->validated('body')]);
        $note->load('author');

        return ApiResponse::success(new CustomerNoteResource($note));
    }

    public function destroy(Customer $customer, CustomerNote $note): Response
    {
        $this->ensureOwned($customer, $note);

        $note->delete();

        return response()->noContent();
    }

    protected function ensureOwned(Customer $customer, CustomerNote $note): void
    {
        abort_unless($note->customer_id === $customer->id, 404);
    }
}
