<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('import_rejects', function (Blueprint $table) {
            $table->id();
            $table->foreignId('import_file_id')->constrained('import_files');
            $table->unsignedInteger('row_number');
            $table->text('raw_data');
            $table->string('reason', 255);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('import_rejects');
    }
};