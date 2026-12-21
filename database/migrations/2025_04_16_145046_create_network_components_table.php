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
        Schema::create('network_components', function (Blueprint $table) {
            $table->id();
            $table->foreignId('competence_id');
            $table->foreignId('attention_network_id')->nullable();
            $table->string('code');
            $table->string('name')->nullable();
            $table->softDeletes();
            $table->timestamps();

            $table->unique(['competence_id', 'code'], 'network_components_competence_code_unique');
            $table->index('attention_network_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('network_components');
    }
};
