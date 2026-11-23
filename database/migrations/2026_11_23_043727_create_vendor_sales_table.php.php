<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vendor_sales', function (Blueprint $table) {
            $table->id();
            $table->foreignId('import_file_id')->constrained('import_files');
            $table->date('sale_date');
            $table->string('vendor_name', 80);
            $table->string('item_name', 100);
            $table->unsignedInteger('quantity');
            $table->decimal('amount', 10, 2);
            $table->char('row_hash', 64)->unique();
            $table->timestamps();

            $table->index('sale_date');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vendor_sales');
    }
};