<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('jobwork_issues', function (Blueprint $table) {
            if (!Schema::hasColumn('jobwork_issues', 'casting_voucher_id')) {
                $table->foreignId('casting_voucher_id')
                    ->nullable()
                    ->after('job_worker_id')
                    ->constrained('vacuum_vouchers')
                    ->restrictOnDelete();
            }
        });
    }

    public function down(): void
    {
        Schema::table('jobwork_issues', function (Blueprint $table) {
            if (Schema::hasColumn('jobwork_issues', 'casting_voucher_id')) {
                $table->dropConstrainedForeignId('casting_voucher_id');
            }
        });
    }
};
