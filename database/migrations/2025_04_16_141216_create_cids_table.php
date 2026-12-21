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
        Schema::create('cids', function (Blueprint $table) {
            $table->id();
            $table->foreignId('competence_id');
            $table->string('code');
            $table->string('name')->nullable();
            $table->string('grievance')->nullable();
            $table->string('gender')->nullable();
            $table->string('stadium')->nullable();
            $table->integer('irradiated_fields')->nullable();
            $table->softDeletes();
            $table->timestamps();

            $table->unique(['competence_id', 'code'], 'cids_competence_code_unique');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('cids');
    }
};
