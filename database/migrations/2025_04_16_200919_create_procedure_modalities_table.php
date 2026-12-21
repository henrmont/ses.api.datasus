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
        Schema::create('procedure_modalities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('procedure_id');
            $table->foreignId('modality_id');
            $table->softDeletes();
            $table->timestamps();

            $table->unique(['procedure_id', 'modality_id'], 'procedure_modalities_unique');
            $table->index('modality_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('procedure_modalities');
    }
};
