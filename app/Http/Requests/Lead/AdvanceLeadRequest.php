<?php

namespace App\Http\Requests\Lead;

use App\Enums\LeadStage;
use App\Http\Requests\Lead\Concerns\ValidatesContactPhone;
use App\Models\Lead;
use App\Rules\JalaliDate;
use App\Rules\ValidLeadOption;
use App\Rules\ValidOtherValues;
use App\Support\IranianFormats;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AdvanceLeadRequest extends FormRequest
{
    use ValidatesContactPhone;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $lead = $this->route('lead');
        $stage = $lead instanceof Lead ? $lead->stage : null;
        $isFunnel11 = $stage === LeadStage::Funnel11;
        $isFunnel21 = $stage === LeadStage::Funnel21;
        $isFunnel22 = $stage === LeadStage::Funnel22;
        $isFunnel3 = $stage === LeadStage::Funnel3;
        $isNotInterested = $isFunnel3 && $this->filled('not_interested_reason_id');
        $customerLocked = $lead instanceof Lead && $lead->customer_locked;
        $contactUserId = $lead instanceof Lead ? $lead->customerUser?->user_id : null;

        $required = $isFunnel11 ? 'required' : 'nullable';
        $customerRequired = ($isFunnel11 && ! $customerLocked) ? 'required' : 'nullable';

        return [
            // 1-1 -> 2-1: contact / customer / address
            'phone' => [
                $required, 'string', 'regex:'.IranianFormats::PHONE,
                Rule::unique('users', 'phone_number')->ignore($contactUserId),
            ],
            'organizational_position' => [$required, new ValidLeadOption('organizational_position')],
            'contact_email' => [
                'nullable', 'email', 'max:255',
                Rule::unique('users', 'email')->ignore($contactUserId),
            ],
            'industry' => [$customerRequired, new ValidLeadOption('industry')],
            'other_industry' => [
                'nullable',
                new ValidLeadOption('industry'),
                Rule::requiredIf(fn () => $isFunnel11 && ! $customerLocked && $this->input('industry') === 'other'),
            ],
            'number_of_employees' => ['nullable', 'integer', 'min:0'],
            'organization_email' => ['nullable', 'email', 'max:255'],
            'city_id' => [$customerRequired, 'integer', 'exists:cities,id'],
            'address_detail' => [$customerRequired, 'string'],
            'address_name' => ['nullable', 'string', 'max:255'],
            'postal_code' => ['nullable', 'string', 'regex:'.IranianFormats::POSTAL_CODE],

            // 2-1 -> 2-2
            'order_size' => [Rule::requiredIf($isFunnel21), 'nullable', new ValidLeadOption('order_size')],
            'purchase_intent' => ['nullable', new ValidLeadOption('purchase_intent')],
            'request_category_id' => ['nullable', 'integer', 'exists:lead_categories,id'],
            'request_title' => [Rule::requiredIf($isFunnel21), 'nullable', 'string'],

            // 2-2 -> Funnel 3
            // sady: انتخاب روش جلسه (شوروم/حضور در محل مشتری/فست‌ترک) برای تحویل به فروش الزامی است
            'connection_type' => ['nullable', Rule::requiredIf($isFunnel22), new ValidLeadOption('connection_type')],
            'other_values' => ['nullable', 'array', new ValidOtherValues],
            // sady: برای تحویل به فروش، زمان شوروم یا اطلاعات مراجعه حضوری الزامی است
            'customer_site_suggested_date' => [
                Rule::requiredIf(fn () => $isFunnel22 && $this->input('connection_type') === 'customer_site'),
                'nullable',
                new JalaliDate,
            ],
            'customer_site_suggested_time' => [
                Rule::requiredIf(fn () => $isFunnel22 && $this->input('connection_type') === 'customer_site'),
                'nullable',
                'string',
                'max:10',
            ],
            'customer_site_address' => [
                Rule::requiredIf(fn () => $isFunnel22 && $this->input('connection_type') === 'customer_site'),
                'nullable',
                'string',
            ],
            'showroom_slot_id' => [
                Rule::requiredIf(fn () => $isFunnel22 && $this->input('connection_type') === 'showroom'),
                'nullable',
                'integer',
                'exists:showroom_slots,id',
            ],

            // Funnel 3 (gate + items)
            'not_interested_reason_id' => [
                'nullable', 'integer',
                Rule::exists('rejection_reasons', 'id')->where('context', 'lead_not_interested')->whereNull('deleted_at'),
            ],
            'not_interested_notes' => ['nullable', 'string'],
            'information_discrepancy' => ['nullable', 'boolean'],
            'information_discrepancy_notes' => [
                'nullable', 'string', 'max:2000',
                Rule::requiredIf(fn () => $isFunnel3 && $this->boolean('information_discrepancy')),
            ],

            // Funnel 3 (صدور کد پیش‌فاکتور و ماندن در همین مرحله)
            // sady: ثبت عدم علاقه نیازی به حجم خرید/بودجه ندارد
            'purchase_volume' => [Rule::requiredIf($isFunnel3 && ! $isNotInterested), 'nullable', 'numeric', 'min:0'],
            'total_budget' => [Rule::requiredIf($isFunnel3 && ! $isNotInterested), 'nullable', 'numeric', 'min:0'],
        ] + $this->contactPhoneRules();
    }
}
