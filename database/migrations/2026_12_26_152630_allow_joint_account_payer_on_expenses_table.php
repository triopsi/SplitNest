<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Allow a household's joint account to pay expenses without inventing a participant. */
return new class extends Migration
{
    /**
     * Keep existing participant payers and represent the joint account with a null payer.
     */
    public function up(): void
    {
        Schema::table('expenses', function (Blueprint $table) {
            $table->unsignedBigInteger('payer_id')->nullable()->change();
        });
    }

    /**
     * Refuse a rollback that would lose existing joint-account assignments.
     */
    public function down(): void
    {
        if (DB::table('expenses')->whereNull('payer_id')->exists()) {
            throw new RuntimeException('Reassign joint-account expenses to participants before rolling back.');
        }

        Schema::table('expenses', function (Blueprint $table) {
            $table->unsignedBigInteger('payer_id')->nullable(false)->change();
        });
    }
};
