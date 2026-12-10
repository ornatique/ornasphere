<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('jobwork_raw_stock_allocations', function (Blueprint $table) {
            $table->unsignedBigInteger('direct_receive_item_id')->nullable()->after('voucher_item_id');
            $table->foreign('direct_receive_item_id', 'raw_issue_direct_receive_fk')
                ->references('id')->on('jobwork_receive_items')->restrictOnDelete();
            $table->unique(['jobwork_issue_id', 'direct_receive_item_id'], 'raw_issue_direct_receive_unique');
        });
    }

    public function down(): void
    {
        if (DB::table('jobwork_raw_stock_allocations')->whereNotNull('direct_receive_item_id')->exists()) {
            throw new RuntimeException('Direct receive raw-stock allocations exist; reconcile them before rolling back.');
        }

        Schema::table('jobwork_raw_stock_allocations', function (Blueprint $table) {
            $table->dropUnique('raw_issue_direct_receive_unique');
            $table->dropForeign('raw_issue_direct_receive_fk');
            $table->dropColumn('direct_receive_item_id');
        });
    }
};
