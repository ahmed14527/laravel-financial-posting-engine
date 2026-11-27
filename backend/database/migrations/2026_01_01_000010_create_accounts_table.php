<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('accounts', function (Blueprint $table): void {
            $table->string('code', 20)->primary();
            $table->string('name_en', 120);
            $table->string('name_ar', 120);
            $table->string('category', 30)->index();
            $table->boolean('is_passthrough_default')->default(false);
            $table->boolean('is_selectable_for_invoice_line')->default(true);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('accounts');
    }
};
