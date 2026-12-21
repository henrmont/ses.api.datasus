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
        Schema::create('organization_forms', function (Blueprint $table) {
            $table->id();
            $table->foreignId('competence_id');
            $table->foreignId('group_id');
            $table->foreignId('subgroup_id');
            $table->string('code');
            $table->string('name')->nullable();
            $table->softDeletes();
            $table->timestamps();

            $table->unique(['competence_id', 'group_id', 'subgroup_id', 'code'], 'organization_forms_competence_hierarchy_code_unique');
            $table->index('group_id');
            $table->index('subgroup_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('organization_forms');
    }
};
