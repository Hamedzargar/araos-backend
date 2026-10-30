<?php

namespace App\Http\Requests\Production;

use App\Enums\ProductionSlotStatus;
use App\Models\ProductionSlot;
use Carbon\Carbon;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateProductionSlotRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'headcount' => ['nullable', 'integer', 'min:1'],
            'status' => ['nullable', Rule::enum(ProductionSlotStatus::class)],
        ];
    }

    /**
     * A past shift cannot be edited.
     */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                $slot = $this->route('productionSlot');

                if ($slot instanceof ProductionSlot && $slot->date !== null && $slot->date->lt(Carbon::today())) {
                    $validator->errors()->add('date', 'امکان ویرایش شیفت گذشته وجود ندارد.');
                }
            },
        ];
    }
}
