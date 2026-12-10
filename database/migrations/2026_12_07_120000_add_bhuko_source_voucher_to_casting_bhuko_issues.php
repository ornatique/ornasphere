<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('casting_bhuko_issues', function (Blueprint $table) {
            $table->foreignId('source_vacuum_voucher_id')
                ->nullable()
                ->after('vacuum_voucher_id')
                ->constrained('vacuum_vouchers')
                ->nullOnDelete();
        });

        // Existing Bhuko usage was against the same voucher's own receipts.
        DB::table('casting_bhuko_issues')
            ->whereNull('source_vacuum_voucher_id')
            ->update(['source_vacuum_voucher_id' => DB::raw('vacuum_voucher_id')]);
    }

    public function down(): void
    {
        Schema::table('casting_bhuko_issues', function (Blueprint $table) {
            $table->dropConstrainedForeignId('source_vacuum_voucher_id');
        });
    }
};
