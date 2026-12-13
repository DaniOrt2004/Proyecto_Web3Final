<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('disponibilidad_abogado')) {
            Schema::create('disponibilidad_abogado', function (Blueprint $table) {
                $table->increments('id_disponibilidad');
                $table->integer('id_abogado');
                $table->unsignedTinyInteger('dia_semana'); // 1 = lunes, 7 = domingo
                $table->time('hora_inicio');
                $table->time('hora_fin');
                $table->boolean('activo')->default(true);
                $table->timestamps();
                $table->foreign('id_abogado', 'disp_abogado_fk')->references('id_abogado')->on('abogados')->cascadeOnDelete();
                $table->unique(['id_abogado', 'dia_semana', 'hora_inicio'], 'disp_abogado_hora_unique');
                $table->index(['id_abogado', 'dia_semana', 'activo'], 'disp_abogado_dia_idx');
            });
        }

        if (! Schema::hasTable('citas')) {
            Schema::create('citas', function (Blueprint $table) {
                $table->increments('id_cita');
                $table->integer('id_cliente');
                $table->integer('id_abogado');
                $table->integer('id_solicitud')->nullable();
                $table->dateTime('fecha_hora_inicio'); // hora local de America/La_Paz
                $table->dateTime('fecha_hora_fin');
                $table->dateTime('fecha_propuesta_inicio')->nullable();
                $table->dateTime('fecha_propuesta_fin')->nullable();
                $table->text('motivo');
                $table->string('estado', 20)->default('pendiente');
                $table->string('motivo_respuesta', 1000)->nullable();
                $table->timestamps();
                $table->foreign('id_cliente', 'citas_cliente_fk')->references('id_cliente')->on('clientes')->cascadeOnDelete();
                $table->foreign('id_abogado', 'citas_abogado_fk')->references('id_abogado')->on('abogados')->cascadeOnDelete();
                $table->foreign('id_solicitud', 'citas_solicitud_fk')->references('id_solicitud')->on('solicitudes')->nullOnDelete();
                $table->index(['id_cliente', 'estado', 'fecha_hora_inicio'], 'citas_cliente_estado_fecha_idx');
                $table->index(['id_abogado', 'estado', 'fecha_hora_inicio'], 'citas_abogado_estado_fecha_idx');
            });
        }
    }

    public function down(): void
    {
        // Appointment records are preserved by design; rollback never deletes data.
    }
};
