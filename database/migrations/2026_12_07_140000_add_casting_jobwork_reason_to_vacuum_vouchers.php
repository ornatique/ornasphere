<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('vacuum_vouchers', 'casting_jobwork_reason')) {
            Schema::table('vacuum_vouchers', function (Blueprint $table) {
                $table->text('casting_jobwork_reason')->nullable()->after('remarks');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('vacuum_vouchers', 'casting_jobwork_reason')) {
            Schema::table('vacuum_vouchers', function (Blueprint $table) {
                $table->dropColumn('casting_jobwork_reason');
            });
        }
    }
};
