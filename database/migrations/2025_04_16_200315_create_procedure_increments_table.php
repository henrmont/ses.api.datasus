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
        Schema::create('procedure_increments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('procedure_id');
            $table->foreignId('license_id');
            $table->decimal('hospital_percentage_procedure_value', 12, 2)->default(0);
            $table->decimal('outpatient_percentage_procedure_value', 12, 2)->default(0);
            $table->decimal('profissional_percentage_procedure_value', 12, 2)->default(0);
            $table->softDeletes();
            $table->timestamps();

            $table->unique(['procedure_id', 'license_id'], 'procedure_increments_unique');
            $table->index('license_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('procedure_increments');
    }
};
