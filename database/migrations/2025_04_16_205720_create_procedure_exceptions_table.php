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
        Schema::create('procedure_exceptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('restriction_procedure_id');
            $table->foreignId('procedure_id');
            $table->foreignId('register_id');
            $table->foreignId('compatible_procedure_id');
            $table->foreignId('compatible_register_id');
            $table->string('type');
            $table->softDeletes();
            $table->timestamps();

            $table->unique(['restriction_procedure_id', 'procedure_id', 'register_id', 'compatible_procedure_id', 'compatible_register_id', 'type'], 'procedure_exceptions_unique');
            $table->index('procedure_id');
            $table->index('compatible_procedure_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('procedure_exceptions');
    }
};
