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
        Schema::create('procedure_cids', function (Blueprint $table) {
            $table->id();
            $table->foreignId('procedure_id');
            $table->foreignId('cid_id');
            $table->boolean('is_main')->default(false);
            $table->softDeletes();
            $table->timestamps();

            $table->unique(['procedure_id', 'cid_id'], 'procedure_cids_unique');
            $table->index('cid_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('procedure_cids');
    }
};
