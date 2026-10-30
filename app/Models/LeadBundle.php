<?php

namespace App\Models;

use App\Casts\JalaliDate;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['lead_id', 'bundle_id', 'quantity', 'bundle_needed_date'])]
class LeadBundle extends Model
{
    protected $table = 'lead_bundles';

    protected $casts = [
        'quantity' => 'decimal:2',
        'bundle_needed_date' => JalaliDate::class,
    ];

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    public function bundle(): BelongsTo
    {
        return $this->belongsTo(Bundle::class);
    }
}
