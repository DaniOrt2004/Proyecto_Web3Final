<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('llamadas') || ! Schema::hasTable('citas')) return;

        if (Schema::hasColumn('llamadas', 'id_solicitud')) {
            $column = DB::selectOne('SELECT IS_NULLABLE FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ?', ['llamadas', 'id_solicitud']);
            if ($column && $column->IS_NULLABLE !== 'YES') {
                $constraint = DB::selectOne('SELECT CONSTRAINT_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ? AND referenced_table_name IS NOT NULL LIMIT 1', ['llamadas', 'id_solicitud']);
                if ($constraint) Schema::table('llamadas', fn (Blueprint $table) => $table->dropForeign($constraint->CONSTRAINT_NAME));
                Schema::table('llamadas', fn (Blueprint $table) => $table->integer('id_solicitud')->nullable()->change());
            }
            $foreign = DB::selectOne('SELECT CONSTRAINT_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ? AND referenced_table_name = ?', ['llamadas', 'id_solicitud', 'solicitudes']);
            if (! $foreign) Schema::table('llamadas', fn (Blueprint $table) => $table->foreign('id_solicitud')->references('id_solicitud')->on('solicitudes')->cascadeOnDelete());
        }

        if (! Schema::hasColumn('llamadas', 'id_cita')) {
            Schema::table('llamadas', function (Blueprint $table) {
                $table->unsignedInteger('id_cita')->nullable();
            });
        } else {
            $column = DB::selectOne('SELECT COLUMN_TYPE FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ?', ['llamadas', 'id_cita']);
            if ($column && strtolower($column->COLUMN_TYPE) !== 'int unsigned') {
                Schema::table('llamadas', fn (Blueprint $table) => $table->unsignedInteger('id_cita')->nullable()->change());
            }
        }

        $foreign = DB::selectOne('SELECT CONSTRAINT_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ? AND referenced_table_name = ?', ['llamadas', 'id_cita', 'citas']);
        if (! $foreign) Schema::table('llamadas', fn (Blueprint $table) => $table->foreign('id_cita')->references('id_cita')->on('citas')->cascadeOnDelete());
        if (! Schema::hasIndex('llamadas', 'llamadas_cita_estado_idx')) Schema::table('llamadas', fn (Blueprint $table) => $table->index(['id_cita', 'estado', 'id_llamada'], 'llamadas_cita_estado_idx'));
    }

    public function down(): void
    {
        // Existing call history must survive rollback; reverse changes are intentionally non-destructive.
    }
};
