<?php

namespace Database\Seeders\Crm;

class CrmDemoData
{
    /**
     * @return array<int, array<string, mixed>>
     */
    public static function leads(): array
    {
        return [
            [
                'organization_name' => 'آرمان تجارت پارس',
                'trade_name' => 'آرمان تجارت',
                'industry' => 'banking_insurance_financial',
                'full_name' => 'علی رضایی',
                'phone' => '09120001001',
                'email' => 'ali@arman-demo.ir',
                'organizational_unit' => 'marketing',
                'organizational_position' => 'manager',
                'lead_type' => 'pull',
                'interaction_type' => 'phone',
                'request_title' => 'کمپین تبلیغاتی سالانه',
                'order_size' => 'large',
                'purchase_intent' => 'approved_budget_defined_time',
                'total_budget' => 5000000000,
                'purchase_volume' => 1000,
                'connection_type' => 'showroom',
                'pool' => 'first_pool',
                'bundle' => 'mohana',
                'bundle_quantity' => 20,
            ],
            [
                'organization_name' => 'استارتاپ نوآور',
                'trade_name' => 'نوآور',
                'industry' => 'startup',
                'full_name' => 'سارا محمدی',
                'phone' => '09120001002',
                'email' => 'sara@navaar-demo.ir',
                'organizational_unit' => 'hr',
                'organizational_position' => 'senior_expert',
                'lead_type' => 'push',
                'interaction_type' => 'in_person',
                'request_title' => 'تجهیز تیم فروش',
                'order_size' => 'medium',
                'purchase_intent' => 'approx_budget_defined_time',
                'total_budget' => 2500000000,
                'purchase_volume' => 500,
                'connection_type' => 'customer_site',
                'pool' => 'second_pool',
                'bundle' => 'chele-neshin',
                'bundle_quantity' => 30,
            ],
            [
                'organization_name' => 'پتروشیمی خلیج فارس',
                'trade_name' => 'خلیج فارس',
                'industry' => 'petrochemical_oil_gas_pharma',
                'full_name' => 'رضا کریمی',
                'phone' => '09120001003',
                'email' => 'reza@khalij-demo.ir',
                'organizational_unit' => 'ceo_office',
                'organizational_position' => 'manager',
                'lead_type' => 'pull',
                'interaction_type' => 'direct',
                'request_title' => 'هدایای رویداد سالانه',
                'order_size' => 'large',
                'purchase_intent' => 'definite_need_undefined_time',
                'total_budget' => 8000000000,
                'purchase_volume' => 2000,
                'connection_type' => 'fast_track',
                'pool' => 'first_pool',
                'bundle' => 'arama',
                'bundle_quantity' => 15,
            ],
            [
                'organization_name' => 'صنایع فولاد آریا',
                'trade_name' => 'فولاد آریا',
                'industry' => 'industrial_manufacturing',
                'full_name' => 'مریم احمدی',
                'phone' => '09120001004',
                'email' => 'maryam@aria-demo.ir',
                'organizational_unit' => 'procurement',
                'organizational_position' => 'expert',
                'lead_type' => 'pull',
                'interaction_type' => 'phone',
                'request_title' => 'بررسی تأمین‌کننده هدایای سازمانی',
                'order_size' => 'medium',
                'purchase_intent' => 'research_comparison',
                'total_budget' => 3000000000,
                'purchase_volume' => 750,
                'connection_type' => 'showroom',
                'pool' => 'third_pool',
                'bundle' => 'shab-avaz',
                'bundle_quantity' => 50,
            ],
            [
                'organization_name' => 'فناوری اطلاعات پارس',
                'trade_name' => 'فناوری پارس',
                'industry' => 'it_tech',
                'full_name' => 'حسین نوری',
                'phone' => '09120001005',
                'email' => 'hossein@pars-it-demo.ir',
                'organizational_unit' => 'marketing',
                'organizational_position' => 'consultant',
                'lead_type' => 'push',
                'interaction_type' => 'in_person',
                'request_title' => 'آشنایی با محصولات',
                'order_size' => 'small',
                'purchase_intent' => 'no_budget_curiosity',
                'total_budget' => 800000000,
                'purchase_volume' => 150,
                'connection_type' => 'customer_site',
                'pool' => 'fourth_pool',
                'bundle' => 'simple-package',
                'bundle_quantity' => 10,
            ],
            [
                'organization_name' => 'مواد غذایی بهار',
                'trade_name' => 'بهار',
                'industry' => 'fmcg',
                'full_name' => 'زهرا موسوی',
                'phone' => '09120001006',
                'email' => 'zahra@bahar-demo.ir',
                'organizational_unit' => 'hr',
                'organizational_position' => 'manager',
                'lead_type' => 'pull',
                'interaction_type' => 'phone',
                'request_title' => 'هدایای کارکنان',
                'order_size' => 'large',
                'purchase_intent' => 'approved_budget_defined_time',
                'total_budget' => 6000000000,
                'purchase_volume' => 1200,
                'connection_type' => 'showroom',
                'pool' => 'first_pool',
                'bundle' => 'mohana',
                'bundle_quantity' => 25,
            ],
        ];
    }

    /**
     * @return array<int, string>
     */
    public static function organizationNames(): array
    {
        return array_column(self::leads(), 'organization_name');
    }
}
