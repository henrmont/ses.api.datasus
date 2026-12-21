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
        Schema::create('procedure_sia_sihs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('procedure_id');
            $table->foreignId('sia_sih_id');
            $table->string('type');
            $table->softDeletes();
            $table->timestamps();

            $table->unique(['procedure_id', 'sia_sih_id', 'type'], 'procedure_sia_sihs_unique');
            $table->index('sia_sih_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('procedure_sia_sihs');
    }
};
