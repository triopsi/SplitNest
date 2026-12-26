<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Allow recurring bills to be distributed monthly while preserving existing due-month accounting. */
return new class extends Migration
{
    /** Opt existing and new costs out of monthly distribution by default. */
    public function up(): void
    {
        Schema::table('expenses', function (Blueprint $table): void {
            $table->boolean('monthly_distribution')->default(false);
        });
    }

    /** Remove the optional planning preference without changing billing schedules. */
    public function down(): void
    {
        Schema::table('expenses', function (Blueprint $table): void {
            $table->dropColumn('monthly_distribution');
        });
    }
};
