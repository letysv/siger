<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('partidas', function (Blueprint $table) {
            $table->string('lugar_entrega', 255)->nullable()->after('observaciones');
            $table->foreignId('departamento_solicitante_material_id')
                ->nullable()
                ->after('departamento_id')
                ->constrained('cat_departamentos')
                ->restrictOnDelete();
            $table->string('material_estado_flujo', 40)->nullable()->after('nombre_quien_recibe_material');
            $table->foreignId('entrega_adq_por')->nullable()->after('material_estado_flujo')->constrained('users')->restrictOnDelete();
            $table->dateTime('entrega_adq_at')->nullable()->after('entrega_adq_por');
            $table->string('entrega_adq_recibe')->nullable()->after('entrega_adq_at');
            $table->text('entrega_adq_observaciones')->nullable()->after('entrega_adq_recibe');
            $table->json('entrega_adq_evidencias')->nullable()->after('entrega_adq_observaciones');
            $table->foreignId('material_recibido_por')->nullable()->after('entrega_adq_evidencias')->constrained('users')->restrictOnDelete();
            $table->dateTime('material_recibido_at')->nullable()->after('material_recibido_por');
            $table->text('material_recibido_observaciones')->nullable()->after('material_recibido_at');
            $table->foreignId('direccion_informada_por')->nullable()->after('material_recibido_observaciones')->constrained('users')->restrictOnDelete();
            $table->dateTime('direccion_informada_at')->nullable()->after('direccion_informada_por');
            $table->text('direccion_informada_observaciones')->nullable()->after('direccion_informada_at');
        });

        Schema::table('historial_turnados', function (Blueprint $table) {
            $table->unsignedBigInteger('servicio_folio_destino_id')->nullable()->change();
            $table->foreignId('estado_id')->nullable()->after('usuario_id')->constrained('cat_estados')->restrictOnDelete();
            $table->text('observaciones')->nullable()->after('motivo');
            $table->json('responsables_snapshot')->nullable()->after('observaciones');
        });

        Schema::table('solicitudes_materiales', function (Blueprint $table) {
            $table->string('tipo_flujo', 30)->default('RF017')->after('partida_id');
            $table->foreignId('departamento_solicitante_id')->nullable()->after('tipo_flujo')->constrained('cat_departamentos')->restrictOnDelete();
            $table->foreignId('departamento_atencion_id')->nullable()->after('departamento_solicitante_id')->constrained('cat_departamentos')->restrictOnDelete();
            $table->foreignId('entregado_rm_por')->nullable()->after('partida_generada_id')->constrained('users')->restrictOnDelete();
            $table->dateTime('entregado_rm_at')->nullable()->after('entregado_rm_por');
            $table->string('recibe_pieza_nombre')->nullable()->after('entregado_rm_at');
            $table->foreignId('recibido_rm_por')->nullable()->after('recibe_pieza_nombre')->constrained('users')->restrictOnDelete();
            $table->dateTime('recibido_rm_at')->nullable()->after('recibido_rm_por');
            $table->foreignId('direccion_informada_por')->nullable()->after('recibido_rm_at')->constrained('users')->restrictOnDelete();
            $table->dateTime('direccion_informada_at')->nullable()->after('direccion_informada_por');
            $table->text('direccion_informada_observaciones')->nullable()->after('direccion_informada_at');
            $table->json('evidencias_adq')->nullable()->after('direccion_informada_observaciones');
            $table->string('adq_recibe_rm')->nullable()->after('evidencias_adq');
        });
    }

    public function down(): void
    {
        Schema::table('solicitudes_materiales', function (Blueprint $table) {
            $table->dropConstrainedForeignId('departamento_solicitante_id');
            $table->dropConstrainedForeignId('departamento_atencion_id');
            $table->dropConstrainedForeignId('entregado_rm_por');
            $table->dropConstrainedForeignId('recibido_rm_por');
            $table->dropConstrainedForeignId('direccion_informada_por');
            $table->dropColumn([
                'tipo_flujo',
                'entregado_rm_at',
                'recibe_pieza_nombre',
                'recibido_rm_at',
                'direccion_informada_at',
                'direccion_informada_observaciones',
                'evidencias_adq',
                'adq_recibe_rm',
            ]);
        });

        Schema::table('historial_turnados', function (Blueprint $table) {
            $table->dropConstrainedForeignId('estado_id');
            $table->dropColumn(['observaciones', 'responsables_snapshot']);
        });

        Schema::table('partidas', function (Blueprint $table) {
            $table->dropConstrainedForeignId('departamento_solicitante_material_id');
            $table->dropConstrainedForeignId('entrega_adq_por');
            $table->dropConstrainedForeignId('material_recibido_por');
            $table->dropConstrainedForeignId('direccion_informada_por');
            $table->dropColumn([
                'lugar_entrega',
                'material_estado_flujo',
                'entrega_adq_at',
                'entrega_adq_recibe',
                'entrega_adq_observaciones',
                'entrega_adq_evidencias',
                'material_recibido_at',
                'material_recibido_observaciones',
                'direccion_informada_at',
                'direccion_informada_observaciones',
            ]);
        });
    }
};
