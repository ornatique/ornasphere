<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('jobwork_issue_casting_allocations', function (Blueprint $table) {
            $table->boolean('is_manual')->default(false)->after('allocated_weight');
        });
    }

    public function down(): void
    {
        Schema::table('jobwork_issue_casting_allocations', function (Blueprint $table) {
            $table->dropColumn('is_manual');
        });
    }
};
