<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        DB::table('items')->update(['opening_balance_side' => DB::raw("CASE WHEN opening_balance_side = 'dr' THEN 'cr' ELSE 'dr' END")]);
        DB::statement("ALTER TABLE items ALTER COLUMN opening_balance_side SET DEFAULT 'cr'");
    }

    public function down(): void
    {
        DB::table('items')->update(['opening_balance_side' => DB::raw("CASE WHEN opening_balance_side = 'cr' THEN 'dr' ELSE 'cr' END")]);
        DB::statement("ALTER TABLE items ALTER COLUMN opening_balance_side SET DEFAULT 'dr'");
    }
};
