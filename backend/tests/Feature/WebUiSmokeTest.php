<?php

namespace Tests\Feature;

use App\Models\CreditNote;
use App\Models\Invoice;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WebUiSmokeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_all_arabic_rtl_pages_render_successfully(): void
    {
        $invoice = Invoice::query()->firstOrFail();
        $creditNote = CreditNote::query()->firstOrFail();

        $urls = [
            '/',
            '/customers',
            '/invoices',
            '/invoices/create',
            "/invoices/{$invoice->id}",
            '/credit-notes',
            "/credit-notes/{$creditNote->id}",
            '/postings',
            '/accounts',
            '/accounts/4420',
            '/accounts/2170',
            '/accounts/2190',
            '/accounts/1130',
            '/accounting-interpretation',
            '/audit-logs',
        ];

        foreach ($urls as $url) {
            $this->get($url)
                ->assertOk()
                ->assertSee('dir="rtl"', false);
        }
    }
}
