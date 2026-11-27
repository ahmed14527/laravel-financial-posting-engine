<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invoices', function (Blueprint $table): void {
            $table->id();
            $table->string('invoice_number', 50)->unique();
            $table->foreignId('customer_id')->constrained('customers')->restrictOnDelete();
            $table->char('currency', 3)->default('SAR');
            $table->string('status', 20)->default('draft')->index();
            $table->string('credit_status', 20)->default('none')->index();
            $table->date('issue_date')->nullable();
            $table->date('due_date')->nullable();
            $table->timestamp('issued_at')->nullable()->index();
            $table->bigInteger('subtotal_minor')->default(0);
            $table->bigInteger('vat_total_minor')->default(0);
            $table->bigInteger('total_minor')->default(0);
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['status', 'issued_at']);
            $table->index(['customer_id', 'status']);
        });

        Schema::create('invoice_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('invoice_id')->constrained('invoices')->cascadeOnDelete();
            $table->unsignedSmallInteger('line_number');
            $table->string('description', 255);
            $table->unsignedInteger('quantity')->default(1);
            $table->bigInteger('unit_price_minor');
            $table->string('account_code', 20);
            $table->string('cost_center', 64)->default('GENERAL')->index();
            $table->boolean('is_passthrough')->default(false)->index();
            $table->string('tax_treatment', 30);
            $table->unsignedInteger('vat_rate_bps')->default(1500);
            $table->bigInteger('net_amount_minor');
            $table->bigInteger('vat_amount_minor');
            $table->bigInteger('gross_amount_minor');
            $table->timestamps();

            $table->foreign('account_code')->references('code')->on('accounts')->restrictOnDelete();
            $table->unique(['invoice_id', 'line_number']);
            $table->index('account_code');
        });

        if (in_array(DB::getDriverName(), ['mysql', 'pgsql'], true)) {
            DB::statement('ALTER TABLE invoice_lines ADD CONSTRAINT invoice_lines_quantity_positive CHECK (quantity > 0)');
            DB::statement('ALTER TABLE invoice_lines ADD CONSTRAINT invoice_lines_unit_price_positive CHECK (unit_price_minor > 0)');
            DB::statement('ALTER TABLE invoice_lines ADD CONSTRAINT invoice_lines_gross_matches_net_plus_vat CHECK (gross_amount_minor = net_amount_minor + vat_amount_minor)');
            DB::statement('ALTER TABLE invoices ADD CONSTRAINT invoices_total_matches_subtotal_plus_vat CHECK (total_minor = subtotal_minor + vat_total_minor)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('invoice_lines');
        Schema::dropIfExists('invoices');
    }
};
