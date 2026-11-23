<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users');
            $table->enum('order_type', ['walk_in', 'pre_order'])->default('walk_in');
            $table->dateTime('pickup_at')->nullable();
            $table->enum('status', ['pending', 'paid', 'preparing', 'ready', 'claimed', 'cancelled'])
                  ->default('pending');
            $table->enum('payment_method', ['cash', 'wallet', 'gcash_mock'])->default('cash');
            $table->enum('payment_status', ['unpaid', 'paid', 'failed', 'refunded'])->default('unpaid');
            $table->decimal('total_amount', 10, 2)->default(0);
            $table->char('qr_token', 64)->nullable()->unique();
            $table->timestamps();

            $table->index(['user_id', 'created_at']);
            $table->index(['status', 'pickup_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('orders');
    }
};