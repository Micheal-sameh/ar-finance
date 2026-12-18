<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('receipt_books', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            // The printed number of the book itself; unique across all services.
            $table->unsignedInteger('book_number')->unique();
            // The first and last serial printed in the book (inclusive).
            $table->unsignedBigInteger('serial_from');
            $table->unsignedBigInteger('serial_to');
            $table->timestamps();

            $table->index(['serial_from', 'serial_to']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('receipt_books');
    }
};
