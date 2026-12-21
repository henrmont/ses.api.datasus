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
        Schema::create('procedure_conditioned_rules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('procedure_id');
            $table->foreignId('conditioned_rule_id');
            $table->softDeletes();
            $table->timestamps();

            $table->unique(['procedure_id', 'conditioned_rule_id'], 'procedure_conditioned_rules_unique');
            $table->index('conditioned_rule_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('procedure_conditioned_rules');
    }
};
