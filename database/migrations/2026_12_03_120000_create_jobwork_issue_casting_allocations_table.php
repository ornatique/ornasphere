<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('jobwork_issue_casting_allocations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('jobwork_issue_id')->constrained('jobwork_issues')->cascadeOnDelete();
            $table->foreignId('casting_voucher_id')->constrained('vacuum_vouchers')->restrictOnDelete();
            $table->decimal('allocated_weight', 15, 3);
            $table->timestamps();
            $table->unique(['company_id', 'jobwork_issue_id', 'casting_voucher_id'], 'jica_company_issue_voucher_unique');
            $table->index(['company_id', 'casting_voucher_id'], 'jica_company_voucher_index');
        });

        // Preserve existing explicit links by moving their raw net weight into the allocation ledger.
        DB::statement(<<<'SQL'
            INSERT INTO jobwork_issue_casting_allocations
                (company_id, jobwork_issue_id, casting_voucher_id, allocated_weight, created_at, updated_at)
            SELECT
                ji.company_id,
                ji.id,
                ji.casting_voucher_id,
                SUM(jii.net_wt),
                CURRENT_TIMESTAMP,
                CURRENT_TIMESTAMP
            FROM jobwork_issues AS ji
            INNER JOIN jobwork_issue_items AS jii ON jii.jobwork_issue_id = ji.id
            INNER JOIN items AS item ON item.id = jii.item_id AND item.company_id = ji.company_id
            WHERE ji.casting_voucher_id IS NOT NULL
              AND LOWER(item.jobwork_item_type) = 'raw'
            GROUP BY ji.company_id, ji.id, ji.casting_voucher_id
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('jobwork_issue_casting_allocations');
    }
};
