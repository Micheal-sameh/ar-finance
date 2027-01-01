<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // debit/credit stay in the service's base currency. These are filled
        // only for a line on an account held in another currency.
        Schema::table('journal_lines', function (Blueprint $table) {
            $table->string('currency', 3)->nullable()->after('credit');
            $table->decimal('exchange_rate', 18, 8)->nullable()->after('currency');
            $table->decimal('foreign_amount', 18, 2)->nullable()->after('exchange_rate');
        });
    }

    public function down(): void
    {
        Schema::table('journal_lines', function (Blueprint $table) {
            $table->dropColumn(['currency', 'exchange_rate', 'foreign_amount']);
        });
    }
};
