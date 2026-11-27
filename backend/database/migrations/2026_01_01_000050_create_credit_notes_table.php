<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('credit_notes', function (Blueprint $table): void {
            $table->id();
            $table->string('credit_note_number', 50)->unique();
            $table->foreignId('invoice_id')->constrained('invoices')->restrictOnDelete();
            $table->foreignId('customer_id')->constrained('customers')->restrictOnDelete();
            $table->char('currency', 3)->default('SAR');
            $table->string('status', 20)->default('draft')->index();
            $table->text('reason');
            $table->date('issue_date')->nullable();
            $table->timestamp('issued_at')->nullable()->index();
            $table->bigInteger('subtotal_minor')->default(0);
            $table->bigInteger('vat_total_minor')->default(0);
            $table->bigInteger('total_minor')->default(0);
            $table->timestamps();

            $table->index(['invoice_id', 'status']);
        });

        $driver = DB::getDriverName();

        if ($driver === 'mysql') {
            // MySQL 8.0 equivalent of a partial unique index:
            // Virtual generated column is 1 when status = 'issued' and NULL otherwise (NULLs are distinct in UNIQUE indexes).
            DB::statement("ALTER TABLE credit_notes ADD COLUMN issued_lock TINYINT UNSIGNED GENERATED ALWAYS AS (IF(status = 'issued', 1, NULL)) VIRTUAL");
            DB::statement('CREATE UNIQUE INDEX credit_notes_unique_issued_invoice_idx ON credit_notes (invoice_id, issued_lock)');
            DB::statement('ALTER TABLE credit_notes ADD CONSTRAINT credit_notes_total_matches_subtotal_plus_vat CHECK (total_minor = subtotal_minor + vat_total_minor)');
        } elseif ($driver === 'pgsql') {
            DB::statement("CREATE UNIQUE INDEX credit_notes_unique_issued_invoice_idx ON credit_notes (invoice_id) WHERE status = 'issued'");
            DB::statement('ALTER TABLE credit_notes ADD CONSTRAINT credit_notes_total_matches_subtotal_plus_vat CHECK (total_minor = subtotal_minor + vat_total_minor)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('credit_notes');
    }
};
