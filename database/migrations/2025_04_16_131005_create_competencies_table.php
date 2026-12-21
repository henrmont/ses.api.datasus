<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('competences', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->boolean('is_current')->default(false);
            $table->softDeletes();
            $table->timestamps();
        });

        // Garante no máximo uma competência vigente (ignorando as excluídas).
        DB::statement('CREATE UNIQUE INDEX competences_single_current_unique ON competences (is_current) WHERE is_current = true AND deleted_at IS NULL');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('competences');
    }
};
