<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        Schema::table('jobwork_issues', fn (Blueprint $table) => $table->foreignId('source_receive_id')->nullable()->constrained('jobwork_receives')->restrictOnDelete());
    }
    public function down(): void {
        Schema::table('jobwork_issues', fn (Blueprint $table) => $table->dropConstrainedForeignId('source_receive_id'));
    }
};
