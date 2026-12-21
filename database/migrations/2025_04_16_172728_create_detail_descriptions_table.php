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
        Schema::create('detail_descriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('competence_id');
            $table->foreignId('detail_id');
            $table->text('description')->nullable();
            $table->softDeletes();
            $table->timestamps();

            $table->unique('detail_id');
            $table->index('competence_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('detail_descriptions');
    }
};
