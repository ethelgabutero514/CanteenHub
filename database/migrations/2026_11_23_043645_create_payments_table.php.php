<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('orders');
            $table->string('provider', 30)->default('mock_gcash');
            $table->string('provider_ref', 60)->unique();
            $table->decimal('amount', 10, 2);
            $table->enum('status', ['created', 'paid', 'declined', 'expired'])->default('created');
            $table->string('webhook_signature', 128)->nullable();
            $table->boolean('signature_valid')->nullable();
            $table->dateTime('paid_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payments');
    }
};