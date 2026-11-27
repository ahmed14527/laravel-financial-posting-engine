<?php

namespace Database\Seeders;

use App\Enums\TaxTreatment;
use App\Models\Customer;
use App\Services\CreditNoteIssuanceService;
use App\Services\DocumentNumberGenerator;
use App\Services\InvoiceCreationService;
use App\Services\InvoiceIssuanceService;
use Illuminate\Database\Seeder;

class DemoFinancialSeeder extends Seeder
{
    public function run(): void
    {
        if (Customer::query()->exists()) {
            return;
        }

        $numberGenerator = app(DocumentNumberGenerator::class);
        $invoiceCreator = app(InvoiceCreationService::class);
        $invoiceIssuer = app(InvoiceIssuanceService::class);
        $creditNoteIssuer = app(CreditNoteIssuanceService::class);

        $alMadar = Customer::query()->create([
            'code' => $numberGenerator->nextCustomerCode(),
            'name' => 'شركة المدار للتقنية المتقدمة',
            'vat_number' => '310123456700003',
            'email' => 'billing@almadar-demo.sa',
            'phone' => '+966500000101',
            'address' => 'الرياض، حي العليا، المملكة العربية السعودية',
        ]);

        $alNukhbah = Customer::query()->create([
            'code' => $numberGenerator->nextCustomerCode(),
            'name' => 'شركة النخبة للعقارات التجارية',
            'vat_number' => '310987654300003',
            'email' => 'finance@alnukhbah-demo.sa',
            'phone' => '+966500000102',
            'address' => 'جدة، طريق الملك عبدالعزيز، المملكة العربية السعودية',
        ]);

        $alRuwad = Customer::query()->create([
            'code' => $numberGenerator->nextCustomerCode(),
            'name' => 'مؤسسة الرواد للاستثمار والتطوير',
            'vat_number' => '310555444300003',
            'email' => 'accounts@alruwad-demo.sa',
            'phone' => '+966500000103',
            'address' => 'الدمام، الحي التجاري، المملكة العربية السعودية',
        ]);

        // Demo 1: Exact specification example — Backend Services SAR 1,000.00 + VAT 15% SAR 150.00 = SAR 1,150.00
        $invoice1 = $invoiceCreator->create([
            'customer_id' => $alMadar->id,
            'notes' => 'فاتورة نموذجية: خدمات أنظمة خلفية (1,000 ريال + 15% ضريبة قيمة مضافة).',
            'lines' => [
                [
                    'description' => 'خدمات تطوير الأنظمة الخلفية (Backend Services)',
                    'quantity' => 1,
                    'unit_price_minor' => 100_000, // SAR 1,000.00
                    'account_code' => '4420',
                    'cost_center' => 'TECH-SERVICES',
                    'is_passthrough' => false,
                    'tax_treatment' => TaxTreatment::Taxable->value,
                    'vat_rate_bps' => 1500,
                ],
            ],
        ], actor: 'seeder');
        $invoiceIssuer->issue($invoice1->id, actor: 'seeder');

        // Demo 2: Real-estate management fee (4210) + commercial rental revenue (4320) + Owner pass-through (2190, out of scope)
        $invoice2 = $invoiceCreator->create([
            'customer_id' => $alNukhbah->id,
            'notes' => 'تشمل رسوم إدارة عقار وإيراد إيجار تجاري ومبلغاً عابراً لمستحقات المالك مستبعداً من الإيرادات.',
            'lines' => [
                [
                    'description' => 'رسوم إدارة العقار الشهرية - برج الأعمال',
                    'quantity' => 1,
                    'unit_price_minor' => 250_000, // SAR 2,500.00
                    'account_code' => '4210',
                    'cost_center' => 'PROP-OPS',
                    'is_passthrough' => false,
                    'tax_treatment' => TaxTreatment::Taxable->value,
                    'vat_rate_bps' => 1500,
                ],
                [
                    'description' => 'إيراد تأجير معرض تجاري - الدور الأرضي',
                    'quantity' => 1,
                    'unit_price_minor' => 800_000, // SAR 8,000.00
                    'account_code' => '4320',
                    'cost_center' => 'COMMERCIAL',
                    'is_passthrough' => false,
                    'tax_treatment' => TaxTreatment::Taxable->value,
                    'vat_rate_bps' => 1500,
                ],
                [
                    'description' => 'تحصيل إيجار لصالح مالك العقار (مبلغ عابر - خارج نطاق الضريبة)',
                    'quantity' => 1,
                    'unit_price_minor' => 1_500_000, // SAR 15,000.00
                    'account_code' => '2190',
                    'cost_center' => 'OWNER-TRUST',
                    'is_passthrough' => true,
                    'tax_treatment' => TaxTreatment::OutOfScope->value,
                    'vat_rate_bps' => 0,
                ],
            ],
        ], actor: 'seeder');
        $invoiceIssuer->issue($invoice2->id, actor: 'seeder');

        // Demo 3: Issued invoice + Full Credit Note reversal (preserves original movements and records -1,000 / -150)
        $invoice3 = $invoiceCreator->create([
            'customer_id' => $alRuwad->id,
            'notes' => 'فاتورة مصدرة ثم تم إصدار إشعار دائن كامل لعكس الأثر المالي دون تعديل السجلات الأصلية.',
            'lines' => [
                [
                    'description' => 'استشارة تكامل أنظمة مالية (Backend Services)',
                    'quantity' => 1,
                    'unit_price_minor' => 100_000, // SAR 1,000.00
                    'account_code' => '4420',
                    'cost_center' => 'TECH-SERVICES',
                    'is_passthrough' => false,
                    'tax_treatment' => TaxTreatment::Taxable->value,
                    'vat_rate_bps' => 1500,
                ],
            ],
        ], actor: 'seeder');
        $invoiceIssuer->issue($invoice3->id, actor: 'seeder');
        $creditNoteIssuer->createAndIssue(
            invoiceId: $invoice3->id,
            reason: 'إلغاء أمر العمل بناءً على اتفاق الطرفين قبل بدء التنفيذ',
            actor: 'seeder',
        );

        // Demo 4: Draft invoice ready for interactive issuance testing in the UI
        $invoiceCreator->create([
            'customer_id' => $alMadar->id,
            'notes' => 'فاتورة مسودة جاهزة لتجربة الإصدار والترحيل التلقائي ومفتاح عدم التكرار (Idempotency-Key).',
            'lines' => [
                [
                    'description' => 'خدمات دعم وتشغيل الأنظمة الخلفية - الربع الحالي',
                    'quantity' => 2,
                    'unit_price_minor' => 75_000, // 2 * SAR 750.00 = SAR 1,500.00
                    'account_code' => '4420',
                    'cost_center' => 'TECH-SERVICES',
                    'is_passthrough' => false,
                    'tax_treatment' => TaxTreatment::Taxable->value,
                    'vat_rate_bps' => 1500,
                ],
            ],
        ], actor: 'seeder');
    }
}
