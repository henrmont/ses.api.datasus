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
        Schema::create('procedures', function (Blueprint $table) {
            $table->id();
            $table->foreignId('competence_id');
            $table->foreignId('group_id')->nullable();
            $table->foreignId('subgroup_id')->nullable();
            $table->foreignId('organization_form_id')->nullable();
            $table->foreignId('financing_id')->nullable();
            $table->foreignId('heading_id')->nullable();
            $table->string('code');
            $table->string('name')->nullable();
            $table->string('complexity')->nullable();
            $table->string('gender')->nullable();
            $table->integer('max_execution')->nullable();
            $table->integer('days_of_stay')->nullable();
            $table->integer('time_of_stay')->nullable();
            $table->integer('points')->nullable();
            $table->integer('min_age')->nullable();
            $table->integer('max_age')->nullable();
            $table->decimal('hospital_procedure_value', 12, 2)->default(0);
            $table->decimal('outpatient_procedure_value', 12, 2)->default(0);
            $table->decimal('profissional_procedure_value', 12, 2)->default(0);
            $table->softDeletes();
            $table->timestamps();

            $table->unique(['competence_id', 'code'], 'procedures_competence_code_unique');
            $table->index('group_id');
            $table->index('subgroup_id');
            $table->index('organization_form_id');
            $table->index('financing_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('procedures');
    }
};
