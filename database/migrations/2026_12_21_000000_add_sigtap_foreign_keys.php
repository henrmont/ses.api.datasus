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
        // Criadas numa migration à parte, depois de todas as tabelas existirem,
        // para não depender da ordem dos timestamps das migrations de criação.
        // Atenção: o cascade só age em exclusão definitiva (forceDelete), não em soft delete.

        Schema::table('attention_networks', function (Blueprint $table) {
            $table->foreign('competence_id')->references('id')->on('competences')->cascadeOnDelete();
        });

        Schema::table('groups', function (Blueprint $table) {
            $table->foreign('competence_id')->references('id')->on('competences')->cascadeOnDelete();
        });

        Schema::table('financings', function (Blueprint $table) {
            $table->foreign('competence_id')->references('id')->on('competences')->cascadeOnDelete();
        });

        Schema::table('headings', function (Blueprint $table) {
            $table->foreign('competence_id')->references('id')->on('competences')->cascadeOnDelete();
        });

        Schema::table('details', function (Blueprint $table) {
            $table->foreign('competence_id')->references('id')->on('competences')->cascadeOnDelete();
        });

        Schema::table('licenses', function (Blueprint $table) {
            $table->foreign('competence_id')->references('id')->on('competences')->cascadeOnDelete();
        });

        Schema::table('modalities', function (Blueprint $table) {
            $table->foreign('competence_id')->references('id')->on('competences')->cascadeOnDelete();
        });

        Schema::table('ocupations', function (Blueprint $table) {
            $table->foreign('competence_id')->references('id')->on('competences')->cascadeOnDelete();
        });

        Schema::table('registers', function (Blueprint $table) {
            $table->foreign('competence_id')->references('id')->on('competences')->cascadeOnDelete();
        });

        Schema::table('renasess', function (Blueprint $table) {
            $table->foreign('competence_id')->references('id')->on('competences')->cascadeOnDelete();
        });

        Schema::table('services', function (Blueprint $table) {
            $table->foreign('competence_id')->references('id')->on('competences')->cascadeOnDelete();
        });

        Schema::table('bed_types', function (Blueprint $table) {
            $table->foreign('competence_id')->references('id')->on('competences')->cascadeOnDelete();
        });

        Schema::table('tusses', function (Blueprint $table) {
            $table->foreign('competence_id')->references('id')->on('competences')->cascadeOnDelete();
        });

        Schema::table('cids', function (Blueprint $table) {
            $table->foreign('competence_id')->references('id')->on('competences')->cascadeOnDelete();
        });

        Schema::table('network_components', function (Blueprint $table) {
            $table->foreign('competence_id')->references('id')->on('competences')->cascadeOnDelete();
            $table->foreign('attention_network_id')->references('id')->on('attention_networks')->nullOnDelete();
        });

        Schema::table('subgroups', function (Blueprint $table) {
            $table->foreign('competence_id')->references('id')->on('competences')->cascadeOnDelete();
            $table->foreign('group_id')->references('id')->on('groups')->cascadeOnDelete();
        });

        Schema::table('organization_forms', function (Blueprint $table) {
            $table->foreign('competence_id')->references('id')->on('competences')->cascadeOnDelete();
            $table->foreign('group_id')->references('id')->on('groups')->cascadeOnDelete();
            $table->foreign('subgroup_id')->references('id')->on('subgroups')->cascadeOnDelete();
        });

        Schema::table('service_classifications', function (Blueprint $table) {
            $table->foreign('competence_id')->references('id')->on('competences')->cascadeOnDelete();
            $table->foreign('service_id')->references('id')->on('services')->cascadeOnDelete();
        });

        Schema::table('sia_sihs', function (Blueprint $table) {
            $table->foreign('competence_id')->references('id')->on('competences')->cascadeOnDelete();
        });

        Schema::table('license_groups', function (Blueprint $table) {
            $table->foreign('competence_id')->references('id')->on('competences')->cascadeOnDelete();
        });

        Schema::table('conditioned_rules', function (Blueprint $table) {
            $table->foreign('competence_id')->references('id')->on('competences')->cascadeOnDelete();
        });

        Schema::table('procedure_descriptions', function (Blueprint $table) {
            $table->foreign('competence_id')->references('id')->on('competences')->cascadeOnDelete();
            $table->foreign('procedure_id')->references('id')->on('procedures')->cascadeOnDelete();
        });

        Schema::table('detail_descriptions', function (Blueprint $table) {
            $table->foreign('competence_id')->references('id')->on('competences')->cascadeOnDelete();
            $table->foreign('detail_id')->references('id')->on('details')->cascadeOnDelete();
        });

        Schema::table('procedures', function (Blueprint $table) {
            $table->foreign('competence_id')->references('id')->on('competences')->cascadeOnDelete();
            $table->foreign('group_id')->references('id')->on('groups')->nullOnDelete();
            $table->foreign('subgroup_id')->references('id')->on('subgroups')->nullOnDelete();
            $table->foreign('organization_form_id')->references('id')->on('organization_forms')->nullOnDelete();
            $table->foreign('financing_id')->references('id')->on('financings')->nullOnDelete();
            $table->foreign('heading_id')->references('id')->on('headings')->nullOnDelete();
        });

        Schema::table('procedure_cids', function (Blueprint $table) {
            $table->foreign('procedure_id')->references('id')->on('procedures')->cascadeOnDelete();
            $table->foreign('cid_id')->references('id')->on('cids')->cascadeOnDelete();
        });

        Schema::table('procedure_network_components', function (Blueprint $table) {
            $table->foreign('procedure_id')->references('id')->on('procedures')->cascadeOnDelete();
            $table->foreign('network_component_id')->references('id')->on('network_components')->cascadeOnDelete();
        });

        Schema::table('procedure_compatibles', function (Blueprint $table) {
            $table->foreign('procedure_id')->references('id')->on('procedures')->cascadeOnDelete();
            $table->foreign('register_id')->references('id')->on('registers')->cascadeOnDelete();
            $table->foreign('compatible_procedure_id')->references('id')->on('procedures')->cascadeOnDelete();
            $table->foreign('compatible_register_id')->references('id')->on('registers')->cascadeOnDelete();
        });

        Schema::table('procedure_details', function (Blueprint $table) {
            $table->foreign('procedure_id')->references('id')->on('procedures')->cascadeOnDelete();
            $table->foreign('detail_id')->references('id')->on('details')->cascadeOnDelete();
        });

        Schema::table('procedure_licenses', function (Blueprint $table) {
            $table->foreign('procedure_id')->references('id')->on('procedures')->cascadeOnDelete();
            $table->foreign('license_id')->references('id')->on('licenses')->cascadeOnDelete();
            $table->foreign('license_group_id')->references('id')->on('license_groups')->nullOnDelete();
        });

        Schema::table('procedure_increments', function (Blueprint $table) {
            $table->foreign('procedure_id')->references('id')->on('procedures')->cascadeOnDelete();
            $table->foreign('license_id')->references('id')->on('licenses')->cascadeOnDelete();
        });

        Schema::table('procedure_bed_types', function (Blueprint $table) {
            $table->foreign('procedure_id')->references('id')->on('procedures')->cascadeOnDelete();
            $table->foreign('bed_type_id')->references('id')->on('bed_types')->cascadeOnDelete();
        });

        Schema::table('procedure_modalities', function (Blueprint $table) {
            $table->foreign('procedure_id')->references('id')->on('procedures')->cascadeOnDelete();
            $table->foreign('modality_id')->references('id')->on('modalities')->cascadeOnDelete();
        });

        Schema::table('procedure_ocupations', function (Blueprint $table) {
            $table->foreign('procedure_id')->references('id')->on('procedures')->cascadeOnDelete();
            $table->foreign('ocupation_id')->references('id')->on('ocupations')->cascadeOnDelete();
        });

        Schema::table('procedure_origins', function (Blueprint $table) {
            $table->foreign('procedure_id')->references('id')->on('procedures')->cascadeOnDelete();
            $table->foreign('origin_procedure_id')->references('id')->on('procedures')->cascadeOnDelete();
        });

        Schema::table('procedure_registers', function (Blueprint $table) {
            $table->foreign('procedure_id')->references('id')->on('procedures')->cascadeOnDelete();
            $table->foreign('register_id')->references('id')->on('registers')->cascadeOnDelete();
        });

        Schema::table('procedure_conditioned_rules', function (Blueprint $table) {
            $table->foreign('procedure_id')->references('id')->on('procedures')->cascadeOnDelete();
            $table->foreign('conditioned_rule_id')->references('id')->on('conditioned_rules')->cascadeOnDelete();
        });

        Schema::table('procedure_renasess', function (Blueprint $table) {
            $table->foreign('procedure_id')->references('id')->on('procedures')->cascadeOnDelete();
            $table->foreign('renases_id')->references('id')->on('renasess')->cascadeOnDelete();
        });

        Schema::table('procedure_services', function (Blueprint $table) {
            $table->foreign('procedure_id')->references('id')->on('procedures')->cascadeOnDelete();
            $table->foreign('service_id')->references('id')->on('services')->cascadeOnDelete();
            $table->foreign('service_classification_id')->references('id')->on('service_classifications')->cascadeOnDelete();
        });

        Schema::table('procedure_sia_sihs', function (Blueprint $table) {
            $table->foreign('procedure_id')->references('id')->on('procedures')->cascadeOnDelete();
            $table->foreign('sia_sih_id')->references('id')->on('sia_sihs')->cascadeOnDelete();
        });

        Schema::table('procedure_tusses', function (Blueprint $table) {
            $table->foreign('procedure_id')->references('id')->on('procedures')->cascadeOnDelete();
            $table->foreign('tuss_id')->references('id')->on('tusses')->cascadeOnDelete();
        });

        Schema::table('procedure_exceptions', function (Blueprint $table) {
            $table->foreign('procedure_id')->references('id')->on('procedures')->cascadeOnDelete();
            $table->foreign('restriction_procedure_id')->references('id')->on('procedures')->cascadeOnDelete();
            $table->foreign('register_id')->references('id')->on('registers')->cascadeOnDelete();
            $table->foreign('compatible_procedure_id')->references('id')->on('procedures')->cascadeOnDelete();
            $table->foreign('compatible_register_id')->references('id')->on('registers')->cascadeOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('procedure_exceptions', function (Blueprint $table) {
            $table->dropForeign(['procedure_id']);
            $table->dropForeign(['restriction_procedure_id']);
            $table->dropForeign(['register_id']);
            $table->dropForeign(['compatible_procedure_id']);
            $table->dropForeign(['compatible_register_id']);
        });

        Schema::table('procedure_tusses', function (Blueprint $table) {
            $table->dropForeign(['procedure_id']);
            $table->dropForeign(['tuss_id']);
        });

        Schema::table('procedure_sia_sihs', function (Blueprint $table) {
            $table->dropForeign(['procedure_id']);
            $table->dropForeign(['sia_sih_id']);
        });

        Schema::table('procedure_services', function (Blueprint $table) {
            $table->dropForeign(['procedure_id']);
            $table->dropForeign(['service_id']);
            $table->dropForeign(['service_classification_id']);
        });

        Schema::table('procedure_renasess', function (Blueprint $table) {
            $table->dropForeign(['procedure_id']);
            $table->dropForeign(['renases_id']);
        });

        Schema::table('procedure_conditioned_rules', function (Blueprint $table) {
            $table->dropForeign(['procedure_id']);
            $table->dropForeign(['conditioned_rule_id']);
        });

        Schema::table('procedure_registers', function (Blueprint $table) {
            $table->dropForeign(['procedure_id']);
            $table->dropForeign(['register_id']);
        });

        Schema::table('procedure_origins', function (Blueprint $table) {
            $table->dropForeign(['procedure_id']);
            $table->dropForeign(['origin_procedure_id']);
        });

        Schema::table('procedure_ocupations', function (Blueprint $table) {
            $table->dropForeign(['procedure_id']);
            $table->dropForeign(['ocupation_id']);
        });

        Schema::table('procedure_modalities', function (Blueprint $table) {
            $table->dropForeign(['procedure_id']);
            $table->dropForeign(['modality_id']);
        });

        Schema::table('procedure_bed_types', function (Blueprint $table) {
            $table->dropForeign(['procedure_id']);
            $table->dropForeign(['bed_type_id']);
        });

        Schema::table('procedure_increments', function (Blueprint $table) {
            $table->dropForeign(['procedure_id']);
            $table->dropForeign(['license_id']);
        });

        Schema::table('procedure_licenses', function (Blueprint $table) {
            $table->dropForeign(['procedure_id']);
            $table->dropForeign(['license_id']);
            $table->dropForeign(['license_group_id']);
        });

        Schema::table('procedure_details', function (Blueprint $table) {
            $table->dropForeign(['procedure_id']);
            $table->dropForeign(['detail_id']);
        });

        Schema::table('procedure_compatibles', function (Blueprint $table) {
            $table->dropForeign(['procedure_id']);
            $table->dropForeign(['register_id']);
            $table->dropForeign(['compatible_procedure_id']);
            $table->dropForeign(['compatible_register_id']);
        });

        Schema::table('procedure_network_components', function (Blueprint $table) {
            $table->dropForeign(['procedure_id']);
            $table->dropForeign(['network_component_id']);
        });

        Schema::table('procedure_cids', function (Blueprint $table) {
            $table->dropForeign(['procedure_id']);
            $table->dropForeign(['cid_id']);
        });

        Schema::table('procedures', function (Blueprint $table) {
            $table->dropForeign(['competence_id']);
            $table->dropForeign(['group_id']);
            $table->dropForeign(['subgroup_id']);
            $table->dropForeign(['organization_form_id']);
            $table->dropForeign(['financing_id']);
            $table->dropForeign(['heading_id']);
        });

        Schema::table('detail_descriptions', function (Blueprint $table) {
            $table->dropForeign(['competence_id']);
            $table->dropForeign(['detail_id']);
        });

        Schema::table('procedure_descriptions', function (Blueprint $table) {
            $table->dropForeign(['competence_id']);
            $table->dropForeign(['procedure_id']);
        });

        Schema::table('conditioned_rules', function (Blueprint $table) {
            $table->dropForeign(['competence_id']);
        });

        Schema::table('license_groups', function (Blueprint $table) {
            $table->dropForeign(['competence_id']);
        });

        Schema::table('sia_sihs', function (Blueprint $table) {
            $table->dropForeign(['competence_id']);
        });

        Schema::table('service_classifications', function (Blueprint $table) {
            $table->dropForeign(['competence_id']);
            $table->dropForeign(['service_id']);
        });

        Schema::table('organization_forms', function (Blueprint $table) {
            $table->dropForeign(['competence_id']);
            $table->dropForeign(['group_id']);
            $table->dropForeign(['subgroup_id']);
        });

        Schema::table('subgroups', function (Blueprint $table) {
            $table->dropForeign(['competence_id']);
            $table->dropForeign(['group_id']);
        });

        Schema::table('network_components', function (Blueprint $table) {
            $table->dropForeign(['competence_id']);
            $table->dropForeign(['attention_network_id']);
        });

        Schema::table('cids', function (Blueprint $table) {
            $table->dropForeign(['competence_id']);
        });

        Schema::table('tusses', function (Blueprint $table) {
            $table->dropForeign(['competence_id']);
        });

        Schema::table('bed_types', function (Blueprint $table) {
            $table->dropForeign(['competence_id']);
        });

        Schema::table('services', function (Blueprint $table) {
            $table->dropForeign(['competence_id']);
        });

        Schema::table('renasess', function (Blueprint $table) {
            $table->dropForeign(['competence_id']);
        });

        Schema::table('registers', function (Blueprint $table) {
            $table->dropForeign(['competence_id']);
        });

        Schema::table('ocupations', function (Blueprint $table) {
            $table->dropForeign(['competence_id']);
        });

        Schema::table('modalities', function (Blueprint $table) {
            $table->dropForeign(['competence_id']);
        });

        Schema::table('licenses', function (Blueprint $table) {
            $table->dropForeign(['competence_id']);
        });

        Schema::table('details', function (Blueprint $table) {
            $table->dropForeign(['competence_id']);
        });

        Schema::table('headings', function (Blueprint $table) {
            $table->dropForeign(['competence_id']);
        });

        Schema::table('financings', function (Blueprint $table) {
            $table->dropForeign(['competence_id']);
        });

        Schema::table('groups', function (Blueprint $table) {
            $table->dropForeign(['competence_id']);
        });

        Schema::table('attention_networks', function (Blueprint $table) {
            $table->dropForeign(['competence_id']);
        });
    }
};
