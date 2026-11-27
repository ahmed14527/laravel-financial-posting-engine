<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('posting_batches', function (Blueprint $table): void {
            $table->id();
            $table->string('batch_number', 50)->unique();
            $table->string('source_type', 40);
            $table->unsignedBigInteger('source_id');
            $table->foreignId('invoice_id')->constrained('invoices')->restrictOnDelete();
            $table->string('status', 20)->default('posted')->index();
            $table->timestamp('posted_at')->index();
            $table->timestamp('voided_at')->nullable();
            $table->text('void_reason')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['source_type', 'source_id']);
            $table->index(['invoice_id', 'posted_at']);
        });

        Schema::create('posting_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('posting_batch_id')->constrained('posting_batches')->restrictOnDelete();
            $table->foreignId('invoice_id')->constrained('invoices')->restrictOnDelete();
            $table->string('source_type', 40);
            $table->unsignedBigInteger('source_id');
            $table->string('account_code', 20);
            $table->bigInteger('amount_minor');
            $table->string('cost_center', 64)->default('GENERAL')->index();
            $table->boolean('is_passthrough')->default(false)->index();
            $table->string('description', 255)->nullable();
            $table->timestamps();

            $table->foreign('account_code')->references('code')->on('accounts')->restrictOnDelete();
            $table->index(['account_code', 'created_at']);
            $table->index(['source_type', 'source_id']);
            $table->index('invoice_id');
            $table->index('posting_batch_id');
            $table->index(['cost_center', 'account_code']);
            $table->index(['is_passthrough', 'account_code']);
        });

        $driver = DB::getDriverName();

        if ($driver === 'mysql') {
            // Layer 2 DB-level guarantee on MySQL 8.0 (which has no partial unique indexes):
            // Virtual generated column `active_flag` evaluates to 1 for active rows (deleted_at IS NULL)
            // and NULL for soft-deleted/voided rows. Since MySQL treats NULLs as distinct in UNIQUE indexes,
            // only ONE active batch per (source_type, source_id) can exist while preserving soft-deleted history.
            DB::statement('ALTER TABLE posting_batches ADD COLUMN active_flag TINYINT UNSIGNED GENERATED ALWAYS AS (IF(deleted_at IS NULL, 1, NULL)) VIRTUAL');
            DB::statement('CREATE UNIQUE INDEX posting_batches_unique_active_source_idx ON posting_batches (source_type, source_id, active_flag)');

            // Database-level immutability guards: posted Sub-Ledger movements cannot be modified or deleted.
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER trg_prevent_posting_line_update
                BEFORE UPDATE ON posting_lines
                FOR EACH ROW
                BEGIN
                    SIGNAL SQLSTATE '45000'
                        SET MESSAGE_TEXT = 'posting_lines records are immutable and cannot be updated';
                END
            SQL);

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER trg_prevent_posting_line_delete
                BEFORE DELETE ON posting_lines
                FOR EACH ROW
                BEGIN
                    SIGNAL SQLSTATE '45000'
                        SET MESSAGE_TEXT = 'posting_lines records are immutable and cannot be deleted';
                END
            SQL);
        } elseif ($driver === 'pgsql') {
            DB::statement('CREATE UNIQUE INDEX posting_batches_unique_active_source_idx ON posting_batches (source_type, source_id) WHERE deleted_at IS NULL');

            DB::unprepared(<<<'SQL'
                CREATE OR REPLACE FUNCTION prevent_posting_line_mutation()
                RETURNS trigger AS $$
                BEGIN
                    RAISE EXCEPTION 'posting_lines records are immutable and cannot be updated or deleted'
                        USING ERRCODE = '55000';
                END;
                $$ LANGUAGE plpgsql;

                CREATE TRIGGER trg_prevent_posting_line_mutation
                BEFORE UPDATE OR DELETE ON posting_lines
                FOR EACH ROW
                EXECUTE FUNCTION prevent_posting_line_mutation();
            SQL);
        }
    }

    public function down(): void
    {
        $driver = DB::getDriverName();

        if ($driver === 'mysql') {
            DB::unprepared('DROP TRIGGER IF EXISTS trg_prevent_posting_line_update');
            DB::unprepared('DROP TRIGGER IF EXISTS trg_prevent_posting_line_delete');
        } elseif ($driver === 'pgsql') {
            DB::unprepared('DROP TRIGGER IF EXISTS trg_prevent_posting_line_mutation ON posting_lines');
            DB::unprepared('DROP FUNCTION IF EXISTS prevent_posting_line_mutation()');
        }

        Schema::dropIfExists('posting_lines');
        Schema::dropIfExists('posting_batches');
    }
};
