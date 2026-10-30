<?php

namespace App\Http\Requests\Production;

use App\Enums\ProductionShift;
use App\Enums\ProductionSlotStatus;
use App\Rules\JalaliDate as JalaliDateRule;
use App\Support\JalaliDate;
use Carbon\Carbon;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreProductionSlotRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'date' => ['required', new JalaliDateRule],
            'shift' => ['required', Rule::enum(ProductionShift::class)],
            'headcount' => ['required', 'integer', 'min:1'],
            'status' => ['nullable', Rule::enum(ProductionSlotStatus::class)],
        ];
    }

    /**
     * A shift cannot be opened in the past.
     */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                $date = JalaliDate::parseDateInput($this->input('date'));

                if ($date !== null && $date->lt(Carbon::today())) {
                    $validator->errors()->add('date', 'تاریخ شیفت نمی‌تواند قبل از امروز باشد.');
                }
            },
        ];
    }
}
