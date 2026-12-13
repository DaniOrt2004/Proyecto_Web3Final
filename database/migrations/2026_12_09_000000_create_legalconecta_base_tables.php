<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private array $tables = [
        'usuarios', 'clientes', 'abogados', 'especialidades', 'abogado_especialidad',
        'servicios', 'solicitudes', 'resenas', 'documentos_abogado', 'acciones_admin',
    ];

    public function up(): void
    {
        $existing = array_values(array_filter($this->tables, fn ($table) => Schema::hasTable($table)));
        if ($existing) {
            // Aiven and the original manual installs already have these tables.
            // Never overlay or alter their data from the baseline migration.
            abort_unless(count($existing) === count($this->tables), 500, 'El esquema LegalConecta existente está incompleto; no se modificó.');
            return;
        }

        Schema::create('usuarios', function (Blueprint $table) {
            $table->integer('id_usuario', true);
            $table->string('nombre', 100);
            $table->string('apellido', 100);
            $table->string('correo', 150)->unique('correo');
            $table->string('contrasena', 255);
            $table->enum('rol', ['cliente', 'abogado', 'administrador']);
            $table->enum('estado', ['activo', 'inactivo'])->nullable()->default('activo');
            $table->timestamp('fecha_registro')->useCurrent();
        });

        Schema::create('clientes', function (Blueprint $table) {
            $table->integer('id_cliente', true);
            $table->integer('id_usuario')->unique(Schema::getConnection()->getDriverName() === 'sqlite' ? 'clientes_user_unique' : 'id_usuario');
            $table->string('telefono', 20)->nullable();
            $table->string('direccion', 200)->nullable();
            $table->timestamp('fecha_creacion')->useCurrent();
            $table->foreign('id_usuario', 'fk_cliente_usuario')->references('id_usuario')->on('usuarios')->cascadeOnDelete()->cascadeOnUpdate();
        });

        Schema::create('abogados', function (Blueprint $table) {
            $table->integer('id_abogado', true);
            $table->integer('id_usuario')->unique(Schema::getConnection()->getDriverName() === 'sqlite' ? 'abogados_user_unique' : 'id_usuario');
            $table->string('numero_matricula', 100);
            $table->text('descripcion')->nullable();
            $table->integer('experiencia_anios')->nullable()->default(0);
            $table->string('telefono_profesional', 20)->nullable();
            $table->string('ciudad', 100)->nullable();
            $table->enum('estado_aprobacion', ['pendiente', 'aprobado', 'rechazado'])->default('pendiente');
            $table->dateTime('fecha_aprobacion')->nullable();
            $table->timestamp('fecha_registro')->useCurrent();
            $table->foreign('id_usuario', 'fk_abogado_usuario')->references('id_usuario')->on('usuarios')->cascadeOnDelete()->cascadeOnUpdate();
        });

        Schema::create('especialidades', function (Blueprint $table) {
            $table->integer('id_especialidad', true);
            $table->string('nombre', 100)->unique('nombre');
            $table->text('descripcion')->nullable();
            $table->enum('estado', ['activo', 'inactivo'])->default('activo');
        });

        Schema::create('abogado_especialidad', function (Blueprint $table) {
            $table->integer('id_abogado');
            $table->integer('id_especialidad');
            $table->primary(['id_abogado', 'id_especialidad']);
            $table->index('id_especialidad', 'fk_ae_especialidad');
            $table->foreign('id_abogado', 'fk_ae_abogado')->references('id_abogado')->on('abogados')->cascadeOnDelete()->cascadeOnUpdate();
            $table->foreign('id_especialidad', 'fk_ae_especialidad')->references('id_especialidad')->on('especialidades')->cascadeOnDelete()->cascadeOnUpdate();
        });

        Schema::create('servicios', function (Blueprint $table) {
            $table->integer('id_servicio', true);
            $table->integer('id_abogado');
            $table->string('titulo', 150);
            $table->text('descripcion');
            $table->decimal('precio_referencial', 10, 2)->nullable();
            $table->enum('estado', ['activo', 'inactivo'])->default('activo');
            $table->timestamp('fecha_publicacion')->useCurrent();
            $table->index('id_abogado', 'fk_servicio_abogado');
            $table->foreign('id_abogado', 'fk_servicio_abogado')->references('id_abogado')->on('abogados')->cascadeOnDelete()->cascadeOnUpdate();
        });

        Schema::create('solicitudes', function (Blueprint $table) {
            $table->integer('id_solicitud', true);
            $table->integer('id_cliente');
            $table->integer('id_servicio');
            $table->text('mensaje')->nullable();
            $table->enum('estado', ['pendiente', 'aceptada', 'rechazada', 'finalizada'])->default('pendiente');
            $table->timestamp('fecha_solicitud')->useCurrent();
            $table->index('id_cliente', 'fk_solicitud_cliente');
            $table->index('id_servicio', 'fk_solicitud_servicio');
            $table->foreign('id_cliente', 'fk_solicitud_cliente')->references('id_cliente')->on('clientes')->cascadeOnDelete()->cascadeOnUpdate();
            $table->foreign('id_servicio', 'fk_solicitud_servicio')->references('id_servicio')->on('servicios')->cascadeOnDelete()->cascadeOnUpdate();
        });

        Schema::create('resenas', function (Blueprint $table) {
            $table->integer('id_resena', true);
            $table->integer('id_solicitud')->unique('id_solicitud');
            $table->tinyInteger('calificacion');
            $table->text('comentario')->nullable();
            $table->timestamp('fecha_resena')->useCurrent();
            $table->foreign('id_solicitud', 'fk_resena_solicitud')->references('id_solicitud')->on('solicitudes')->cascadeOnDelete()->cascadeOnUpdate();
        });
        if (in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE resenas ADD CONSTRAINT chk_calificacion CHECK (calificacion BETWEEN 1 AND 5)');
        }

        Schema::create('documentos_abogado', function (Blueprint $table) {
            $table->integer('id_documento', true);
            $table->integer('id_abogado');
            $table->string('tipo_documento', 100);
            $table->string('nombre_archivo', 255);
            $table->string('ruta_archivo', 500);
            $table->enum('estado_revision', ['pendiente', 'aprobado', 'rechazado'])->default('pendiente');
            $table->timestamp('fecha_subida')->useCurrent();
            $table->index('id_abogado', 'fk_documento_abogado');
            $table->foreign('id_abogado', 'fk_documento_abogado')->references('id_abogado')->on('abogados')->cascadeOnDelete()->cascadeOnUpdate();
        });

        Schema::create('acciones_admin', function (Blueprint $table) {
            $table->integer('id_accion', true);
            $table->integer('id_administrador');
            $table->integer('id_abogado')->nullable();
            $table->enum('tipo_accion', ['aprobar', 'rechazar', 'habilitar', 'deshabilitar', 'eliminar']);
            $table->text('descripcion')->nullable();
            $table->timestamp('fecha_accion')->useCurrent();
            $table->index('id_administrador', 'fk_accion_administrador');
            $table->index('id_abogado', 'fk_accion_abogado');
            $table->foreign('id_abogado', 'fk_accion_abogado')->references('id_abogado')->on('abogados')->nullOnDelete()->cascadeOnUpdate();
            $table->foreign('id_administrador', 'fk_accion_administrador')->references('id_usuario')->on('usuarios')->cascadeOnUpdate();
        });
    }

    public function down(): void
    {
        // Keep production history and any manually imported data intact.
    }
};
