<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('casting_metal_issue_items', 'other_metal_item_id')) {
            Schema::table('casting_metal_issue_items', function (Blueprint $table) {
                $table->foreignId('other_metal_item_id')->nullable()->after('other_metal')
                    ->constrained('items')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('casting_metal_issue_items', 'other_metal_item_id')) {
            Schema::table('casting_metal_issue_items', function (Blueprint $table) {
                $table->dropConstrainedForeignId('other_metal_item_id');
            });
        }
    }
};
