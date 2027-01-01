<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('credit_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('invoice_id')->constrained()->cascadeOnDelete();
            $table->foreignId('client_id')->constrained();
            $table->string('credit_note_number', 50);
            $table->date('issue_date');
            $table->string('reason')->nullable();
            $table->string('currency', 3);
            // Copied from the invoice: revenue and VAT reverse at the rate they posted at.
            $table->decimal('exchange_rate', 12, 6)->default(1);
            $table->decimal('subtotal', 18, 2);
            $table->decimal('tax_total', 18, 2);
            $table->decimal('total', 18, 2);
            // What posted, in base currency. base_total is the receivable credit.
            $table->decimal('base_subtotal', 18, 2);
            $table->decimal('base_tax', 18, 2);
            $table->decimal('base_total', 18, 2);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['tenant_id', 'credit_note_number']);
            $table->index(['tenant_id', 'issue_date']);
            $table->index('invoice_id');
            $table->index('client_id');
        });

        Schema::create('credit_note_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('credit_note_id')->constrained()->cascadeOnDelete();
            $table->foreignId('invoice_line_id')->constrained()->cascadeOnDelete();
            $table->string('description');
            $table->decimal('amount', 18, 2);
            $table->decimal('tax_rate', 5, 2)->default(0);
            $table->decimal('tax_amount', 18, 2)->default(0);
            $table->decimal('base_amount', 18, 2);
            $table->foreignId('account_id')->constrained();
            $table->timestamps();

            $table->index('credit_note_id');
        });

        Schema::create('quotations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('client_id')->constrained();
            $table->string('quotation_number', 50);
            $table->date('issue_date');
            $table->date('valid_until')->nullable();
            $table->string('status', 20)->default('draft');
            $table->string('currency', 3)->default('EGP');
            $table->text('notes')->nullable();
            $table->foreignId('converted_invoice_id')->nullable()->constrained('invoices')->nullOnDelete();
            $table->timestamps();

            $table->unique(['tenant_id', 'quotation_number']);
            $table->index(['tenant_id', 'status']);
            $table->index('client_id');
        });

        Schema::create('quotation_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quotation_id')->constrained()->cascadeOnDelete();
            $table->string('description');
            $table->decimal('quantity', 12, 2)->default(1);
            $table->decimal('unit_price', 18, 2);
            $table->decimal('tax_rate', 5, 2)->default(0);
            $table->foreignId('account_id')->constrained();
            $table->timestamps();

            $table->index('quotation_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('quotation_lines');
        Schema::dropIfExists('quotations');
        Schema::dropIfExists('credit_note_lines');
        Schema::dropIfExists('credit_notes');
    }
};
