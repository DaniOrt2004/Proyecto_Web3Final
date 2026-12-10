<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('abogados', function (Blueprint $table) {
            $table->string('qr_pago_path', 500)->nullable();
        });
        Schema::table('solicitudes', function (Blueprint $table) {
            $table->decimal('monto_acordado', 10, 2)->nullable();
        });

        Schema::create('mensajes', function (Blueprint $table) {
            $table->increments('id_mensaje');
            $table->integer('id_solicitud');
            $table->integer('id_remitente');
            $table->text('contenido')->nullable();
            $table->string('archivo_path', 500)->nullable();
            $table->string('tipo', 20)->default('texto');
            $table->timestamp('leido_at')->nullable();
            $table->timestamp('fecha_envio')->useCurrent();
            $table->foreign('id_solicitud')->references('id_solicitud')->on('solicitudes')->cascadeOnDelete();
            $table->foreign('id_remitente')->references('id_usuario')->on('usuarios')->cascadeOnDelete();
            $table->index(['id_solicitud', 'id_mensaje']);
        });

        Schema::create('pagos', function (Blueprint $table) {
            $table->increments('id_pago');
            $table->integer('id_solicitud');
            $table->integer('id_cliente');
            $table->decimal('monto', 10, 2);
            $table->string('comprobante_path', 500);
            $table->string('referencia', 255)->nullable();
            $table->string('estado', 20)->default('pendiente');
            $table->integer('id_revisor')->nullable();
            $table->timestamp('fecha_revision')->nullable();
            $table->timestamp('fecha_pago')->useCurrent();
            $table->foreign('id_solicitud')->references('id_solicitud')->on('solicitudes')->cascadeOnDelete();
            $table->foreign('id_cliente')->references('id_cliente')->on('clientes')->cascadeOnDelete();
            $table->foreign('id_revisor')->references('id_usuario')->on('usuarios')->nullOnDelete();
            $table->index(['id_solicitud', 'estado']);
        });

        Schema::create('notificaciones', function (Blueprint $table) {
            $table->increments('id_notificacion');
            $table->integer('id_usuario');
            $table->string('tipo', 60);
            $table->string('mensaje', 500);
            $table->json('datos')->nullable();
            $table->timestamp('leido_at')->nullable();
            $table->timestamp('fecha_creacion')->useCurrent();
            $table->foreign('id_usuario')->references('id_usuario')->on('usuarios')->cascadeOnDelete();
            $table->index(['id_usuario', 'leido_at', 'id_notificacion']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notificaciones');
        Schema::dropIfExists('pagos');
        Schema::dropIfExists('mensajes');
        Schema::table('solicitudes', fn (Blueprint $table) => $table->dropColumn('monto_acordado'));
        Schema::table('abogados', fn (Blueprint $table) => $table->dropColumn('qr_pago_path'));
    }
};
