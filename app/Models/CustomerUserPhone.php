<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['customer_user_id', 'type', 'number', 'extension', 'is_default'])]
class CustomerUserPhone extends Model
{
    protected $casts = [
        'is_default' => 'boolean',
    ];

    public function customerUser(): BelongsTo
    {
        return $this->belongsTo(CustomerUser::class);
    }
}
