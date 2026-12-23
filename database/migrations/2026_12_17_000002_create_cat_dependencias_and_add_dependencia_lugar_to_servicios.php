<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cat_dependencias', function (Blueprint $table) {
            $table->id();
            $table->foreignId('area_id')->constrained('cat_areas')->restrictOnDelete();
            $table->string('clave', 50);
            $table->string('nombre');
            $table->string('titular')->nullable();
            $table->boolean('activo')->default(true);
            $table->timestamps();
            $table->unique(['area_id', 'clave']);
            $table->index(['area_id', 'activo']);
        });

        Schema::table('servicios', function (Blueprint $table) {
            $table->foreignId('dependencia_id')
                ->nullable()
                ->after('area_solicitante_id')
                ->constrained('cat_dependencias')
                ->restrictOnDelete();
            $table->string('lugar_entrega', 255)
                ->nullable()
                ->after('descripcion');
        });
    }

    public function down(): void
    {
        Schema::table('servicios', function (Blueprint $table) {
            $table->dropConstrainedForeignId('dependencia_id');
            $table->dropColumn('lugar_entrega');
        });

        Schema::dropIfExists('cat_dependencias');
    }
};
