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
        Schema::create('procedure_services', function (Blueprint $table) {
            $table->id();
            $table->foreignId('procedure_id');
            $table->foreignId('service_id');
            $table->foreignId('service_classification_id');
            $table->softDeletes();
            $table->timestamps();

            $table->unique(['procedure_id', 'service_id', 'service_classification_id'], 'procedure_services_unique');
            $table->index('service_id');
            $table->index('service_classification_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('procedure_services');
    }
};
