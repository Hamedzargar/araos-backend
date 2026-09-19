<?php

namespace App\Events;

use App\Models\Supplier;
use Illuminate\Database\Eloquent\Model;

/**
 * A product was detached from a supplier, with an optional reason/notes.
 */
class SupplierGoodsDetached extends AuditableEvent
{
    public function __construct(
        Supplier $supplier,
        ?Model $actor,
        int $productId,
        ?string $reason = null,
        ?string $notes = null,
        array $metadata = [],
    ) {
        parent::__construct($actor, $supplier, 'supplier.goods.detached', [], [], array_merge([
            'product_id' => $productId,
            'reason' => $reason,
            'notes' => $notes,
        ], $metadata));
    }
}