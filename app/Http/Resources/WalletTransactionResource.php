<?php

namespace App\Http\Resources;

use App\Enums\WalletTransactionType;
use App\Models\Credit;
use App\Models\Invoice;
use App\Support\JalaliDate;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Str;

class WalletTransactionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $type = $this->type instanceof WalletTransactionType
            ? $this->type
            : WalletTransactionType::from($this->type);

        $amount = (float) $this->amount;

        return [
            'id' => $this->id,
            'type' => $type->value,
            'type_label' => $type->label(),
            'amount' => $amount,
            'signed_amount' => $type === WalletTransactionType::Credit ? $amount : -$amount,
            'balance_after' => (float) $this->balance_after,
            'notes' => $this->notes,
            'reference' => $this->whenLoaded('reference', fn () => $this->referenceSummary()),
            'created_by' => $this->whenLoaded('creator', fn () => $this->creator ? [
                'id' => $this->creator->id,
                'name' => trim($this->creator->first_name.' '.$this->creator->last_name),
            ] : null),
            'created_at' => JalaliDate::toJalaliDateTime($this->created_at),
        ];
    }

    protected function referenceSummary(): ?array
    {
        if (! $this->reference) {
            return null;
        }

        return [
            'type' => Str::snake(class_basename($this->reference_type)),
            'id' => $this->reference_id,
            'label' => match (true) {
                $this->reference instanceof Invoice => $this->reference->pre_invoice_code,
                $this->reference instanceof Credit => $this->reference->credit_code,
                default => null,
            },
        ];
    }
}
