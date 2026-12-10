<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class IncrementalSchemaMigrationTest extends TestCase
{
    public function test_incremental_case_migration_adds_and_removes_only_requested_structures(): void
    {
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        Schema::create('usuarios', fn (Blueprint $table) => $table->increments('id_usuario'));
        Schema::create('clientes', function (Blueprint $table) { $table->increments('id_cliente'); $table->integer('id_usuario'); });
        Schema::create('abogados', function (Blueprint $table) { $table->increments('id_abogado'); $table->integer('id_usuario'); });
        Schema::create('servicios', function (Blueprint $table) { $table->increments('id_servicio'); $table->integer('id_abogado'); });
        Schema::create('solicitudes', function (Blueprint $table) { $table->increments('id_solicitud'); $table->integer('id_cliente'); $table->integer('id_servicio'); });

        $migration = require database_path('migrations/2026_12_10_000001_add_case_messaging_payments_notifications.php');
        $migration->up();
        $this->assertTrue(Schema::hasColumn('abogados', 'qr_pago_path'));
        $this->assertTrue(Schema::hasColumn('solicitudes', 'monto_acordado'));
        foreach (['mensajes', 'pagos', 'notificaciones'] as $table) $this->assertTrue(Schema::hasTable($table));

        $migration->down();
        $this->assertFalse(Schema::hasColumn('abogados', 'qr_pago_path'));
        $this->assertFalse(Schema::hasColumn('solicitudes', 'monto_acordado'));
        foreach (['mensajes', 'pagos', 'notificaciones'] as $table) $this->assertFalse(Schema::hasTable($table));
    }
}
