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
        Schema::create('procedure_licenses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('procedure_id');
            $table->foreignId('license_id');
            $table->foreignId('license_group_id')->nullable();
            $table->softDeletes();
            $table->timestamps();

            $table->unique(['procedure_id', 'license_id', 'license_group_id'], 'procedure_licenses_unique');
            $table->index('license_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('procedure_licenses');
    }
};
