<?php

namespace Tests\Unit;

use App\Enums\TaxTreatment;
use App\Exceptions\FinancialCalculationException;
use App\Services\InvoiceCalculationService;
use App\Support\Money;
use Database\Seeders\AccountSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MoneyAndCalculationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(AccountSeeder::class);
    }

    public function test_money_parses_decimal_strings_without_floating_point_drift(): void
    {
        $this->assertSame(100_000, Money::parseToMinor('1000.00'));
        $this->assertSame(19_99, Money::parseToMinor('19.99'));
        $this->assertSame(25_50, Money::parseToMinor('25.5'));
        $this->assertSame(1_000_000, Money::parseToMinor('10,000'));
    }

    public function test_vat_calculation_uses_strict_round_half_up(): void
    {
        // Standard example: SAR 1,000.00 (100,000 halalas) @ 15% = SAR 150.00 (15,000 halalas)
        $this->assertSame(15_000, Money::calculatePercentageRoundHalfUp(100_000, 1500));

        // Midpoint .5 cases (ROUND_HALF_UP rounds UP even when quotient is even, unlike ROUND_HALF_EVEN):
        // 10 halalas * 15% = 1.5 -> 2
        $this->assertSame(2, Money::calculatePercentageRoundHalfUp(10, 1500));
        // 30 halalas * 15% = 4.5 -> 5 (banker's rounding would produce 4!)
        $this->assertSame(5, Money::calculatePercentageRoundHalfUp(30, 1500));
        // 50 halalas * 15% = 7.5 -> 8
        $this->assertSame(8, Money::calculatePercentageRoundHalfUp(50, 1500));

        // Below midpoint: 3 halalas * 15% = 0.45 -> 0
        $this->assertSame(0, Money::calculatePercentageRoundHalfUp(3, 1500));
        // Above midpoint: 4 halalas * 15% = 0.60 -> 1
        $this->assertSame(1, Money::calculatePercentageRoundHalfUp(4, 1500));
    }

    public function test_configurable_vat_rate_and_explicit_tax_treatment_on_passthrough_lines(): void
    {
        $service = app(InvoiceCalculationService::class);

        // Configurable 5% VAT rate (500 bps)
        $customVat = $service->calculateLine([
            'description' => 'Custom VAT service',
            'quantity' => 1,
            'unit_price_minor' => 100_000,
            'account_code' => '4420',
            'cost_center' => 'GENERAL',
            'tax_treatment' => TaxTreatment::Taxable->value,
            'vat_rate_bps' => 500,
        ]);
        $this->assertSame(5_000, $customVat['vat_amount_minor']);
        $this->assertSame(105_000, $customVat['gross_amount_minor']);

        // Pass-through 2190 with explicit OutOfScope treatment => 0 VAT
        $passthroughOutOfScope = $service->calculateLine([
            'description' => 'Owner rent collection',
            'quantity' => 1,
            'unit_price_minor' => 500_000,
            'account_code' => '2190',
            'cost_center' => 'OWNER-TRUST',
            'is_passthrough' => true,
            'tax_treatment' => TaxTreatment::OutOfScope->value,
        ]);
        $this->assertTrue($passthroughOutOfScope['is_passthrough']);
        $this->assertSame(0, $passthroughOutOfScope['vat_amount_minor']);

        // Pass-through 2190 with explicit Taxable treatment => 15% VAT (never implicitly assumed!)
        $passthroughTaxable = $service->calculateLine([
            'description' => 'Taxable owner disbursement',
            'quantity' => 1,
            'unit_price_minor' => 100_000,
            'account_code' => '2190',
            'cost_center' => 'OWNER-TRUST',
            'is_passthrough' => true,
            'tax_treatment' => TaxTreatment::Taxable->value,
            'vat_rate_bps' => 1500,
        ]);
        $this->assertTrue($passthroughTaxable['is_passthrough']);
        $this->assertSame(15_000, $passthroughTaxable['vat_amount_minor']);
    }

    public function test_missing_explicit_tax_treatment_is_rejected(): void
    {
        $service = app(InvoiceCalculationService::class);

        $this->expectException(FinancialCalculationException::class);

        $service->calculateLine([
            'description' => 'Owner pass-through without tax classification',
            'quantity' => 1,
            'unit_price_minor' => 100_000,
            'account_code' => '2190',
            'cost_center' => 'OWNER-TRUST',
            'is_passthrough' => true,
        ]);
    }
}
