<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class IncrementalSchemaMigrationTest extends TestCase
{
    public function test_database_sessions_migration_creates_a_shared_table_and_preserves_it_on_rollback(): void
    {
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');

        $migration = require database_path('migrations/2026_12_16_000009_create_database_sessions_table.php');
        $migration->up();

        foreach (['id', 'user_id', 'ip_address', 'user_agent', 'payload', 'last_activity'] as $column) {
            $this->assertTrue(Schema::hasColumn('sessions', $column));
        }
        DB::table('sessions')->insert(['id' => 'existing-session', 'payload' => 'preserve', 'last_activity' => 1]);
        $migration->down();

        $this->assertDatabaseHas('sessions', ['id' => 'existing-session', 'payload' => 'preserve']);
    }

    public function test_base_migration_reproducibly_creates_tables_and_keeps_them_on_rollback(): void
    {
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        $migration = require database_path('migrations/2026_12_09_000000_create_legalconecta_base_tables.php');
        $migration->up();
        foreach (['usuarios', 'clientes', 'abogados', 'especialidades', 'abogado_especialidad', 'servicios', 'solicitudes', 'resenas', 'documentos_abogado', 'acciones_admin'] as $table) $this->assertTrue(Schema::hasTable($table));
        $migration->down();
        $this->assertTrue(Schema::hasTable('usuarios'));
        $this->assertTrue(Schema::hasTable('acciones_admin'));
    }

    public function test_base_migration_does_not_rebuild_complete_existing_tables_or_rows(): void
    {
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        $migration = require database_path('migrations/2026_12_09_000000_create_legalconecta_base_tables.php');
        $migration->up();
        DB::table('usuarios')->insert([
            'nombre' => 'Cuenta existente', 'apellido' => 'Local', 'correo' => 'preservado@example.test',
            'contrasena' => 'hash-ficticio', 'rol' => 'cliente', 'estado' => 'activo',
        ]);

        $tablesBefore = Schema::getTableListing();
        $columnsBefore = Schema::getColumnListing('usuarios');
        $migration->up();

        $this->assertSame($tablesBefore, Schema::getTableListing());
        $this->assertSame($columnsBefore, Schema::getColumnListing('usuarios'));
        $this->assertDatabaseHas('usuarios', ['correo' => 'preservado@example.test', 'nombre' => 'Cuenta existente']);
    }

    public function test_base_migration_aborts_without_completing_a_partial_existing_schema(): void
    {
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        Schema::create('usuarios', function (Blueprint $table) {
            $table->increments('id_usuario');
            $table->string('correo')->unique();
        });
        DB::table('usuarios')->insert(['correo' => 'parcial@example.test']);
        $migration = require database_path('migrations/2026_12_09_000000_create_legalconecta_base_tables.php');

        $exception = null;
        try {
            $migration->up();
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            $exception = $e;
        }

        $this->assertNotNull($exception);
        $this->assertSame(['main.usuarios'], Schema::getTableListing());
        $this->assertDatabaseHas('usuarios', ['correo' => 'parcial@example.test']);
    }

    public function test_admin_audit_migration_adds_structured_fields_and_preserves_existing_rows(): void
    {
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        Schema::create('acciones_admin', function (Blueprint $table) {
            $table->increments('id_accion'); $table->unsignedInteger('id_administrador'); $table->unsignedInteger('id_abogado')->nullable();
            $table->string('tipo_accion'); $table->text('descripcion')->nullable(); $table->timestamp('fecha_accion')->useCurrent();
        });
        DB::table('acciones_admin')->insert(['id_administrador' => 1, 'tipo_accion' => 'aprobar', 'descripcion' => 'Registro existente']);

        $migration = require database_path('migrations/2026_12_13_000004_add_structured_admin_audit.php');
        $migration->up();

        foreach (['entidad_tipo', 'entidad_id', 'estado_anterior', 'estado_nuevo', 'motivo', 'id_cliente', 'id_solicitud', 'id_servicio', 'id_pago', 'id_resena'] as $column) $this->assertTrue(Schema::hasColumn('acciones_admin', $column));
        $this->assertDatabaseHas('acciones_admin', ['id_accion' => 1, 'tipo_accion' => 'aprobar', 'descripcion' => 'Registro existente']);
        $migration->down();
        $this->assertTrue(Schema::hasColumn('acciones_admin', 'motivo'));
        $this->assertDatabaseHas('acciones_admin', ['id_accion' => 1, 'tipo_accion' => 'aprobar']);
    }

    public function test_appointment_duration_migration_is_incremental_and_preserves_existing_availability(): void
    {
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        Schema::create('disponibilidad_abogado', function (Blueprint $table) {
            $table->increments('id_disponibilidad'); $table->integer('id_abogado'); $table->unsignedTinyInteger('dia_semana'); $table->time('hora_inicio'); $table->time('hora_fin'); $table->boolean('activo')->default(true); $table->timestamps();
        });
        DB::table('disponibilidad_abogado')->insert(['id_abogado' => 7, 'dia_semana' => 1, 'hora_inicio' => '09:00', 'hora_fin' => '12:00']);

        $migration = require database_path('migrations/2026_12_15_000007_add_appointment_duration.php');
        $migration->up();
        $this->assertTrue(Schema::hasColumn('disponibilidad_abogado', 'duracion_minutos'));
        $this->assertDatabaseHas('disponibilidad_abogado', ['id_abogado' => 7, 'duracion_minutos' => 60]);
        $migration->down();
        $this->assertTrue(Schema::hasColumn('disponibilidad_abogado', 'duracion_minutos'));
        $this->assertDatabaseHas('disponibilidad_abogado', ['id_abogado' => 7, 'duracion_minutos' => 60]);
    }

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

        $attachmentName = require database_path('migrations/2026_12_11_000002_add_original_name_to_messages.php');
        $attachmentName->up();
        $this->assertTrue(Schema::hasColumn('mensajes', 'nombre_archivo'));
        $attachmentName->down();
        $this->assertFalse(Schema::hasColumn('mensajes', 'nombre_archivo'));

        $voiceCalls = require database_path('migrations/2026_12_12_000003_create_voice_call_tables.php');
        $voiceCalls->up();
        $this->assertTrue(Schema::hasTable('llamadas'));
        $this->assertTrue(Schema::hasColumn('llamadas', 'duracion_segundos'));
        $this->assertTrue(Schema::hasColumn('llamadas', 'conectada_at'));
        $this->assertTrue(Schema::hasTable('senales_llamada'));
        $voiceCalls->down();
        $this->assertFalse(Schema::hasTable('llamadas'));
        $this->assertFalse(Schema::hasTable('senales_llamada'));

        $migration->down();
        $this->assertFalse(Schema::hasColumn('abogados', 'qr_pago_path'));
        $this->assertFalse(Schema::hasColumn('solicitudes', 'monto_acordado'));
        foreach (['mensajes', 'pagos', 'notificaciones'] as $table) $this->assertFalse(Schema::hasTable($table));
    }
}
