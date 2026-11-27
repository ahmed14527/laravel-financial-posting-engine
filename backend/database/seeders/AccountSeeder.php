<?php

namespace Database\Seeders;

use App\Enums\AccountCategory;
use App\Models\Account;
use Illuminate\Database\Seeder;

class AccountSeeder extends Seeder
{
    public function run(): void
    {
        $accounts = [
            [
                'code' => '1130',
                'name_en' => 'Accounts Receivable',
                'name_ar' => 'الذمم المدينة (العملاء)',
                'category' => AccountCategory::Asset,
                'is_passthrough_default' => false,
                'is_selectable_for_invoice_line' => false,
                'is_active' => true,
            ],
            [
                'code' => '2170',
                'name_en' => 'Output VAT',
                'name_ar' => 'ضريبة القيمة المضافة المستحقة (المخرجات)',
                'category' => AccountCategory::Liability,
                'is_passthrough_default' => false,
                'is_selectable_for_invoice_line' => false,
                'is_active' => true,
            ],
            [
                'code' => '2190',
                'name_en' => 'Property Owner Payables',
                'name_ar' => 'مستحقات ملاك العقارات (مبالغ عابرة)',
                'category' => AccountCategory::Liability,
                'is_passthrough_default' => true,
                'is_selectable_for_invoice_line' => true,
                'is_active' => true,
            ],
            [
                'code' => '4210',
                'name_en' => 'Property Management Fees',
                'name_ar' => 'رسوم إدارة العقارات',
                'category' => AccountCategory::Revenue,
                'is_passthrough_default' => false,
                'is_selectable_for_invoice_line' => true,
                'is_active' => true,
            ],
            [
                'code' => '4320',
                'name_en' => 'Commercial Rental Revenue',
                'name_ar' => 'إيرادات التأجير التجاري',
                'category' => AccountCategory::Revenue,
                'is_passthrough_default' => false,
                'is_selectable_for_invoice_line' => true,
                'is_active' => true,
            ],
            [
                'code' => '4420',
                'name_en' => 'Other Revenue',
                'name_ar' => 'إيرادات أخرى',
                'category' => AccountCategory::Revenue,
                'is_passthrough_default' => false,
                'is_selectable_for_invoice_line' => true,
                'is_active' => true,
            ],
        ];

        foreach ($accounts as $account) {
            Account::query()->updateOrCreate(
                ['code' => $account['code']],
                $account
            );
        }
    }
}
