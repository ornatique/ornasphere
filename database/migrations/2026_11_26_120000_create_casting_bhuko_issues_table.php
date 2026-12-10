<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('casting_bhuko_issues', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('vacuum_voucher_id')->constrained('vacuum_vouchers')->cascadeOnDelete();
            $table->foreignId('job_worker_id')->constrained('job_workers')->cascadeOnDelete();
            $table->decimal('bhuko_used', 12, 3)->default(0);
            $table->foreignId('issued_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('issued_at')->nullable();
            $table->timestamps();

            $table->unique(['company_id', 'vacuum_voucher_id'], 'casting_bhuko_issue_voucher_unique');
            $table->index(['company_id', 'job_worker_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('casting_bhuko_issues');
    }
};
