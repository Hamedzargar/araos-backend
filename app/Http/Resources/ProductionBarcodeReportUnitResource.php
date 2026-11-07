<?php

namespace App\Http\Resources;

use App\Support\JalaliDate;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ProductionBarcodeReportUnitResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $operator = $this->qcPassedBy ?? $this->assembledBy;

        return [
            'id' => $this->id,
            'assemble_barcode' => $this->assemble_barcode,
            'production_batch_id' => $this->production_batch_id,
            'production_number' => $this->production_batch_id,
            'product' => $this->whenLoaded('batch.invoiceItem.bundle', fn () => $this->batch?->invoiceItem?->bundle ? [
                'id' => $this->batch->invoiceItem->bundle->id,
                'name' => $this->batch->invoiceItem->bundle->name,
            ] : null),
            'invoice' => $this->whenLoaded('batch.invoiceItem', fn () => $this->batch?->invoiceItem?->invoice ? [
                'id' => $this->batch->invoiceItem->invoice->id,
                'number' => $this->batch->invoiceItem->invoice->pre_invoice_code ?: (string) $this->batch->invoiceItem->invoice->id,
                'pre_invoice_code' => $this->batch->invoiceItem->invoice->pre_invoice_code,
            ] : null),
            'production_line' => $this->whenLoaded('batch', fn () => $this->batch?->production_line?->value),
            'production_line_label' => $this->whenLoaded('batch', fn () => $this->batch?->production_line?->label()),
            'slot' => $this->whenLoaded('batch.slot', fn () => $this->batch?->slot ? [
                'id' => $this->batch->slot->id,
                'date' => JalaliDate::toJalaliDate($this->batch->slot->date),
                'shift' => $this->batch->slot->shift?->value,
                'shift_label' => $this->batch->slot->shift?->label(),
            ] : null),
            'status' => $this->status?->value,
            'status_label' => $this->status?->label(),
            'scan_status' => $this->status?->value === 'qc_passed' ? 'scanned' : 'unscanned',
            'is_scanned' => $this->status?->value === 'qc_passed',
            'scanned_at' => JalaliDate::toJalaliDateTime($this->qc_passed_at),
            'assembled_at' => JalaliDate::toJalaliDateTime($this->assembled_at),
            'operator' => $operator ? [
                'id' => $operator->id,
                'name' => trim($operator->first_name.' '.$operator->last_name),
                'source' => $this->qcPassedBy ? 'qc' : 'assembly',
            ] : null,
            'scrap_reason' => $this->scrap_reason,
            'created_at' => JalaliDate::toJalaliDateTime($this->created_at),
        ];
    }
}
