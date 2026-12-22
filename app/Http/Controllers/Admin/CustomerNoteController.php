<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Customer\StoreCustomerNoteRequest;
use App\Http\Requests\Customer\UpdateCustomerNoteRequest;
use App\Http\Resources\CustomerNoteResource;
use App\Models\Customer;
use App\Models\Note;
use App\Support\ApiResponse;
use App\Support\CustomerNotesFeed;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class CustomerNoteController extends Controller
{
    public function index(Request $request, Customer $customer): JsonResponse
    {
        $this->authorize('view', $customer);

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
        $this->authorize('update', $customer);

        $note = $customer->notes()->create([
            'body' => $request->validated('body'),
            'context' => null,
            'side' => 'crm',
            'stage' => null,
            'noted_by' => $request->user()->id,
        ]);

        $note->load('author');

        return ApiResponse::success(new CustomerNoteResource($note), [], 201);
    }

    public function update(UpdateCustomerNoteRequest $request, Customer $customer, Note $note): JsonResponse
    {
        $this->authorize('update', $customer);

        $this->ensureOwned($customer, $note);

        $note->update(['body' => $request->validated('body')]);
        $note->load('author');

        return ApiResponse::success(new CustomerNoteResource($note));
    }

    public function destroy(Customer $customer, Note $note): Response
    {
        $this->authorize('update', $customer);

        $this->ensureOwned($customer, $note);

        $note->delete();

        return response()->noContent();
    }

    protected function ensureOwned(Customer $customer, Note $note): void
    {
        abort_unless(
            $note->notable_type === Customer::class && (int) $note->notable_id === (int) $customer->id,
            404
        );
    }
}
