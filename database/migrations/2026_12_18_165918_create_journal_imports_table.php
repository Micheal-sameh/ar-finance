<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One uploaded journal spreadsheet: parsed and validated at upload (status
 * "previewed"), then posted by a queued job once the user presses Save,
 * with entries_processed driving the progress bar.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('journal_imports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('status', 20)->default('previewed')->index();
            $table->longText('rows');
            $table->longText('preview');
            $table->unsignedInteger('entries_total');
            $table->unsignedInteger('entries_processed')->default(0);
            $table->text('errors')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('journal_imports');
    }
};
