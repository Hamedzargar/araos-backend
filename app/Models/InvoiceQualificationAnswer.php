<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'invoice_id',
    'crm_qualification_question_id',
    'question_text',
    'question_description',
    'answer_text',
    'score',
])]
class InvoiceQualificationAnswer extends Model
{
    protected $casts = [
        'score' => 'integer',
    ];

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function question(): BelongsTo
    {
        return $this->belongsTo(CrmQualificationQuestion::class, 'crm_qualification_question_id');
    }
}
