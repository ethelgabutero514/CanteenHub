<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('import_files', function (Blueprint $table) {
            $table->id();
            $table->string('filename', 150);
            $table->enum('source_type', ['csv', 'xml', 'json']);
            $table->char('sha256', 64)->unique();
            $table->string('hmac_signature', 128)->nullable();
            $table->boolean('signature_valid')->nullable();
            $table->enum('status', ['accepted', 'rejected', 'partial']);
            $table->unsignedInteger('rows_total')->default(0);
            $table->unsignedInteger('rows_imported')->default(0);
            $table->unsignedInteger('rows_rejected')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('import_files');
    }
};