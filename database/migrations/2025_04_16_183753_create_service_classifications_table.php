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
        Schema::create('service_classifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('competence_id');
            $table->foreignId('service_id');
            $table->string('code');
            $table->string('name')->nullable();
            $table->softDeletes();
            $table->timestamps();

            $table->unique(['competence_id', 'service_id', 'code'], 'service_classifications_competence_service_code_unique');
            $table->index('service_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('service_classifications');
    }
};
