<?php

return [
    'currency' => env('FINANCIAL_CURRENCY', 'SAR'),

    'minor_unit_scale' => 100,

    // Basis points: 1500 = 15.00%
    'default_vat_rate_bps' => (int) env('FINANCIAL_DEFAULT_VAT_RATE_BPS', 1500),

    'default_cost_center' => env('FINANCIAL_DEFAULT_COST_CENTER', 'GENERAL'),

    'accounts' => [
        'accounts_receivable' => '1130',
        'output_vat' => '2170',
        'owner_payables' => '2190',
        'property_management_fees' => '4210',
        'commercial_rental_revenue' => '4320',
        'other_revenue' => '4420',
    ],

    'cost_centers' => [
        'GENERAL' => 'العمليات العامة',
        'PROP-OPS' => 'إدارة العقارات',
        'COMMERCIAL' => 'التأجير التجاري',
        'TECH-SERVICES' => 'الخدمات التقنية',
        'OWNER-TRUST' => 'حسابات أمانات الملاك',
    ],
];
