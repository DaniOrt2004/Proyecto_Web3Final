<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('llamadas')) {
            Schema::create('llamadas', function (Blueprint $table) {
                $table->increments('id_llamada');
                // The original MySQL schema uses signed INT primary keys.
                $table->integer('id_solicitud');
                $table->integer('id_iniciador');
                $table->integer('id_receptor');
                $table->string('estado', 20)->default('ringing');
                $table->timestamp('iniciada_at')->useCurrent();
                $table->timestamp('aceptada_at')->nullable();
                $table->timestamp('conectada_at')->nullable();
                $table->timestamp('oferta_enviada_at')->nullable();
                $table->timestamp('respuesta_enviada_at')->nullable();
                $table->timestamp('finalizada_at')->nullable();
                $table->unsignedInteger('duracion_segundos')->default(0);
                $table->timestamp('latido_iniciador_at')->useCurrent();
                $table->timestamp('latido_receptor_at')->nullable();
                $table->foreign('id_solicitud')->references('id_solicitud')->on('solicitudes')->cascadeOnDelete();
                $table->foreign('id_iniciador')->references('id_usuario')->on('usuarios')->cascadeOnDelete();
                $table->foreign('id_receptor')->references('id_usuario')->on('usuarios')->cascadeOnDelete();
                $table->index(['id_solicitud', 'estado', 'id_llamada'], 'llamadas_caso_estado_idx');
                $table->index(['id_receptor', 'estado', 'iniciada_at'], 'llamadas_receptor_estado_idx');
                $table->index(['id_iniciador', 'estado', 'iniciada_at'], 'llamadas_iniciador_estado_idx');
            });
        }

        if (! Schema::hasTable('senales_llamada')) {
            Schema::create('senales_llamada', function (Blueprint $table) {
                $table->bigIncrements('id_senal');
                $table->unsignedInteger('id_llamada');
                $table->integer('id_emisor');
                $table->integer('id_receptor');
                $table->string('tipo', 24);
                $table->json('contenido');
                $table->timestamp('creada_at')->useCurrent();
                $table->foreign('id_llamada')->references('id_llamada')->on('llamadas')->cascadeOnDelete();
                $table->foreign('id_emisor')->references('id_usuario')->on('usuarios')->cascadeOnDelete();
                $table->foreign('id_receptor')->references('id_usuario')->on('usuarios')->cascadeOnDelete();
                $table->index(['id_llamada', 'id_receptor', 'id_senal'], 'senales_llamada_destino_idx');
                $table->index('creada_at', 'senales_llamada_expiracion_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('senales_llamada');
        Schema::dropIfExists('llamadas');
    }
};
