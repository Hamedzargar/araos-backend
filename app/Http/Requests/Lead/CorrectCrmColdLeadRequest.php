<?php

namespace App\Http\Requests\Lead;

use App\Rules\ValidLeadOption;
use Illuminate\Foundation\Http\FormRequest;

class CorrectCrmColdLeadRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            // sady: فقط فیلدهای Funnel 2-1 قابل ویرایش توسط مدیر CRM هستند
            // (نوع ارتباط/شوروم/مراجعه حضوری اصلاً در این فرم نیست و در کارتابل CRM پر می‌شود)
            'order_size' => ['nullable', new ValidLeadOption('order_size')],
            'purchase_intent' => ['nullable', new ValidLeadOption('purchase_intent')],
            'request_category_id' => ['nullable', 'integer', 'exists:lead_categories,id'],
            'request_title' => ['nullable', 'string'],

            // sady: کارشناس CRM و کارشناس فروش (نگوشیتور) مقصد
            'crm_specialist_id' => ['required', 'integer', 'exists:admins,id'],
            'negotiator_id' => ['required', 'integer', 'exists:admins,id'],

            // sady: نظر / یادداشت اجباری
            'notes' => ['required', 'string', 'min:1', 'max:2000'],
        ];
    }
}
