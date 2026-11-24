<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
{
    Schema::table('audit_log', function (Blueprint $table) {
        $table->char('prev_hash', 64)->nullable()->after('details');
        $table->char('hash', 64)->nullable()->after('prev_hash');
    });
}

public function down(): void
{
    Schema::table('audit_log', function (Blueprint $table) {
        $table->dropColumn(['prev_hash', 'hash']);
    });
}
};
