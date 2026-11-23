<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('wallet_topups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('import_file_id')->constrained('import_files');
            $table->string('topup_ref', 40)->unique();
            $table->foreignId('user_id')->constrained('users');
            $table->string('cashier_name', 80);
            $table->decimal('amount', 10, 2);
            $table->dateTime('topup_at');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wallet_topups');
    }
};