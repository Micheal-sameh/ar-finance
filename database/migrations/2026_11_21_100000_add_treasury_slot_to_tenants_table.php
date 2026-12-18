<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Only one tenant can be the treasury. The request validation catches the
 * normal case; this unique column catches two saves racing each other. It
 * holds true for the treasury and NULL for everyone else (a unique index
 * allows any number of NULLs), and is kept in step with is_treasury by the
 * Tenant model.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $table->boolean('treasury_slot')->nullable()->unique()->after('is_treasury');
        });

        // Keep only the oldest if bad data already holds several treasuries;
        // the others stop being one, so saving them later cannot hit the unique index.
        $firstTreasuryId = DB::table('tenants')->where('is_treasury', true)->orderBy('id')->value('id');

        if ($firstTreasuryId !== null) {
            DB::table('tenants')->where('id', $firstTreasuryId)->update(['treasury_slot' => true]);
            DB::table('tenants')->where('is_treasury', true)->where('id', '!=', $firstTreasuryId)->update(['is_treasury' => false]);
        }
    }

    public function down(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $table->dropUnique(['treasury_slot']);
            $table->dropColumn('treasury_slot');
        });
    }
};
