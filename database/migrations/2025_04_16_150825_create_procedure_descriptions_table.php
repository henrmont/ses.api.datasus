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
        Schema::create('procedure_descriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('competence_id');
            $table->foreignId('procedure_id');
            $table->text('description')->nullable();
            $table->softDeletes();
            $table->timestamps();

            $table->unique('procedure_id');
            $table->index('competence_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('procedure_descriptions');
    }
};
