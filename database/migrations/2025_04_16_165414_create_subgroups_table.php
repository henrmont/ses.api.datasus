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
        Schema::create('subgroups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('competence_id');
            $table->foreignId('group_id');
            $table->string('code');
            $table->string('name')->nullable();
            $table->softDeletes();
            $table->timestamps();

            $table->unique(['competence_id', 'group_id', 'code'], 'subgroups_competence_group_code_unique');
            $table->index('group_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('subgroups');
    }
};
