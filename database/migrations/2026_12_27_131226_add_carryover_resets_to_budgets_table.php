<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Retain dated carryover resets without rewriting receipts or frozen statements. */
return new class extends Migration
{
    /** Store optional reset month boundaries per budget. */
    public function up(): void
    {
        Schema::table('budgets', function (Blueprint $table): void {
            $table->json('carryover_resets')->nullable();
        });
    }

    /** Remove reset boundaries while retaining the original budget and funding records. */
    public function down(): void
    {
        Schema::table('budgets', function (Blueprint $table): void {
            $table->dropColumn('carryover_resets');
        });
    }
};
