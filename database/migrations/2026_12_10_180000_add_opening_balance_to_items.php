<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('items', function (Blueprint $table) {
            $table->decimal('opening_balance_weight', 15, 3)->default(0);
            $table->enum('opening_balance_side', ['dr', 'cr'])->default('dr');
        });
    }

    public function down(): void
    {
        Schema::table('items', fn (Blueprint $table) => $table->dropColumn(['opening_balance_weight', 'opening_balance_side']));
    }
};
