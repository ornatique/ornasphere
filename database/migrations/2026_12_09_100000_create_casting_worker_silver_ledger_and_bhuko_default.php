<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('items', function (Blueprint $table) {
            if (!Schema::hasColumn('items', 'is_system')) {
                $column = $table->boolean('is_system')->default(false);
                if (Schema::hasColumn('items', 'is_active')) {
                    $column->after('is_active');
                }
            }
        });

        Schema::create('casting_worker_silver_ledger', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('job_worker_id')->constrained('job_workers')->cascadeOnDelete();
            $table->string('source_type', 24);
            $table->unsignedBigInteger('source_id');
            $table->enum('entry_type', ['debit', 'credit']);
            $table->decimal('weight', 15, 3);
            $table->string('description', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['company_id', 'source_type', 'source_id'], 'casting_worker_silver_source_unique');
            $table->index(['company_id', 'job_worker_id', 'entry_type'], 'casting_worker_silver_balance_index');
        });

        foreach (DB::table('companies')->select('id')->orderBy('id')->cursor() as $company) {
            $existing = DB::table('items')
                ->where('company_id', $company->id)
                ->whereRaw('LOWER(TRIM(item_name)) = ?', ['bhuko'])
                ->orderBy('id')
                ->first();

            if ($existing) {
                $values = ['is_system' => true, 'metal' => 'bhuko', 'jobwork_item_type' => 'raw', 'updated_at' => now()];
                if (Schema::hasColumn('items', 'is_active')) $values['is_active'] = true;
                DB::table('items')->where('id', $existing->id)->update($values);
                continue;
            }

            $baseCode = 'BHUKO-' . $company->id;
            $code = $baseCode;
            $suffix = 1;
            while (DB::table('items')->where('item_code', $code)->exists()) {
                $code = $baseCode . '-' . $suffix++;
            }

            $values = [
                'company_id' => $company->id,
                'item_name' => 'Bhuko',
                'item_code' => $code,
                'metal' => 'bhuko',
                'jobwork_item_type' => 'raw',
                'is_system' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ];
            if (Schema::hasColumn('items', 'is_active')) {
                $values['is_active'] = true;
            }
            DB::table('items')->insert($values);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('casting_worker_silver_ledger');
        Schema::table('items', function (Blueprint $table) {
            if (Schema::hasColumn('items', 'is_system')) {
                $table->dropColumn('is_system');
            }
        });
    }
};
