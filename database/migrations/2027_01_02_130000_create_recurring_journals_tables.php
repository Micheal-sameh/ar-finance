<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('recurring_journals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('description');
            $table->string('reference')->nullable();
            $table->string('frequency', 10);
            // The date the user chose; monthly and yearly dates are counted from it so they never drift.
            $table->date('anchor_date');
            $table->date('next_due_date');
            $table->date('end_date')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamp('last_run_at')->nullable();
            $table->text('last_error')->nullable();
            $table->foreignId('created_by')->constrained('users');
            $table->timestamps();

            $table->index(['tenant_id', 'next_due_date']);
            $table->index(['is_active', 'next_due_date']);
        });

        Schema::create('recurring_journal_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('recurring_journal_id')->constrained()->cascadeOnDelete();
            // Emptied rather than blocked when the account or center is deleted; the next posting then reports it.
            $table->foreignId('account_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('cost_center_id')->nullable()->constrained('cost_centers')->nullOnDelete();
            // Typed in the account's currency, unlike journal_lines which holds the base currency.
            $table->decimal('debit', 18, 2)->default(0);
            $table->decimal('credit', 18, 2)->default(0);
            $table->string('currency', 3)->nullable();
            $table->decimal('exchange_rate', 18, 8)->nullable();
            $table->string('description')->nullable();
            $table->timestamps();
        });

        Schema::create('recurring_journal_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('recurring_journal_id')->constrained()->cascadeOnDelete();
            $table->date('due_date');
            $table->foreignId('journal_entry_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();

            $table->unique(['recurring_journal_id', 'due_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('recurring_journal_runs');
        Schema::dropIfExists('recurring_journal_lines');
        Schema::dropIfExists('recurring_journals');
    }
};
