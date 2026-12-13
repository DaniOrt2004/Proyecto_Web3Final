<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('acciones_admin')) return;
        // A VARCHAR preserves existing action values while allowing the finite
        // request-state action to be audited without enum truncation.
        Schema::table('acciones_admin', fn (Blueprint $table) => $table->string('tipo_accion', 40)->change());
        Schema::table('acciones_admin', function (Blueprint $table) {
            if (!Schema::hasColumn('acciones_admin', 'entidad_tipo')) $table->string('entidad_tipo', 40)->nullable();
            if (!Schema::hasColumn('acciones_admin', 'entidad_id')) $table->unsignedBigInteger('entidad_id')->nullable();
            if (!Schema::hasColumn('acciones_admin', 'estado_anterior')) $table->string('estado_anterior', 40)->nullable();
            if (!Schema::hasColumn('acciones_admin', 'estado_nuevo')) $table->string('estado_nuevo', 40)->nullable();
            if (!Schema::hasColumn('acciones_admin', 'motivo')) $table->string('motivo', 1000)->nullable();
            if (!Schema::hasColumn('acciones_admin', 'id_cliente')) $table->unsignedInteger('id_cliente')->nullable();
            if (!Schema::hasColumn('acciones_admin', 'id_solicitud')) $table->unsignedInteger('id_solicitud')->nullable();
            if (!Schema::hasColumn('acciones_admin', 'id_servicio')) $table->unsignedInteger('id_servicio')->nullable();
            if (!Schema::hasColumn('acciones_admin', 'id_pago')) $table->unsignedInteger('id_pago')->nullable();
            if (!Schema::hasColumn('acciones_admin', 'id_resena')) $table->unsignedInteger('id_resena')->nullable();
        });
        if (!Schema::hasIndex('acciones_admin', 'acciones_admin_entidad_idx')) {
            Schema::table('acciones_admin', fn (Blueprint $table) => $table->index(['entidad_tipo', 'entidad_id', 'fecha_accion'], 'acciones_admin_entidad_idx'));
        }
    }

    public function down(): void
    {
        // Audit data is valuable history; do not remove its columns on rollback.
    }
};
