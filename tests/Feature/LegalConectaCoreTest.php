<?php

namespace Tests\Feature;

use App\Models\Usuario;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class LegalConectaCoreTest extends TestCase
{
    private array $temporaryUploads = [];

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');

        Schema::create('usuarios', function (Blueprint $table) {
            $table->increments('id_usuario'); $table->string('nombre', 100); $table->string('apellido', 100);
            $table->string('correo', 150)->unique(); $table->string('contrasena'); $table->string('rol'); $table->string('estado')->default('activo'); $table->timestamp('fecha_registro')->useCurrent();
        });
        Schema::create('sessions', function (Blueprint $table) {
            $table->string('id')->primary(); $table->unsignedBigInteger('user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable(); $table->text('user_agent')->nullable();
            $table->longText('payload'); $table->integer('last_activity')->index();
        });
        Schema::create('clientes', function (Blueprint $table) {
            $table->increments('id_cliente'); $table->unsignedInteger('id_usuario')->unique(); $table->string('telefono', 20)->nullable(); $table->string('direccion', 200)->nullable(); $table->timestamp('fecha_creacion')->useCurrent();
        });
        Schema::create('abogados', function (Blueprint $table) {
            $table->increments('id_abogado'); $table->unsignedInteger('id_usuario')->unique(); $table->string('numero_matricula', 100); $table->text('descripcion')->nullable();
            $table->integer('experiencia_anios')->default(0); $table->string('telefono_profesional', 20)->nullable(); $table->string('ciudad', 100)->nullable();
            $table->string('estado_aprobacion')->default('pendiente'); $table->dateTime('fecha_aprobacion')->nullable(); $table->string('qr_pago_path', 500)->nullable(); $table->timestamp('fecha_registro')->useCurrent();
        });
        Schema::create('especialidades', function (Blueprint $table) {
            $table->increments('id_especialidad'); $table->string('nombre', 100)->unique(); $table->string('estado')->default('activo');
        });
        Schema::create('abogado_especialidad', function (Blueprint $table) {
            $table->unsignedInteger('id_abogado'); $table->unsignedInteger('id_especialidad'); $table->primary(['id_abogado', 'id_especialidad']);
        });
        Schema::create('documentos_abogado', function (Blueprint $table) {
            $table->increments('id_documento'); $table->unsignedInteger('id_abogado'); $table->string('tipo_documento', 100);
            $table->string('nombre_archivo', 255); $table->string('ruta_archivo', 500); $table->string('estado_revision')->default('pendiente'); $table->timestamp('fecha_subida')->useCurrent();
        });
        Schema::create('servicios', function (Blueprint $table) {
            $table->increments('id_servicio'); $table->unsignedInteger('id_abogado'); $table->string('titulo', 150); $table->text('descripcion'); $table->decimal('precio_referencial', 10, 2)->nullable(); $table->string('estado')->default('activo'); $table->timestamp('fecha_publicacion')->useCurrent();
        });
        Schema::create('solicitudes', function (Blueprint $table) {
            $table->increments('id_solicitud'); $table->unsignedInteger('id_cliente'); $table->unsignedInteger('id_servicio'); $table->text('mensaje')->nullable(); $table->string('estado')->default('pendiente'); $table->decimal('monto_acordado', 10, 2)->nullable(); $table->timestamp('fecha_solicitud')->useCurrent();
        });
        Schema::create('resenas', function (Blueprint $table) {
            $table->increments('id_resena'); $table->unsignedInteger('id_solicitud')->unique(); $table->unsignedTinyInteger('calificacion'); $table->text('comentario')->nullable(); $table->timestamp('fecha_resena')->useCurrent();
        });
        Schema::create('acciones_admin', function (Blueprint $table) {
            $table->increments('id_accion'); $table->unsignedInteger('id_administrador'); $table->unsignedInteger('id_abogado')->nullable(); $table->string('tipo_accion'); $table->text('descripcion')->nullable(); $table->timestamp('fecha_accion')->useCurrent();
            $table->string('entidad_tipo', 40)->nullable(); $table->unsignedBigInteger('entidad_id')->nullable(); $table->string('estado_anterior', 40)->nullable(); $table->string('estado_nuevo', 40)->nullable(); $table->string('motivo', 1000)->nullable();
        });
        Schema::create('mensajes', function (Blueprint $table) {
            $table->increments('id_mensaje'); $table->integer('id_solicitud'); $table->integer('id_remitente'); $table->text('contenido')->nullable(); $table->string('archivo_path', 500)->nullable(); $table->string('nombre_archivo')->nullable(); $table->string('tipo', 20)->default('texto'); $table->timestamp('leido_at')->nullable(); $table->timestamp('fecha_envio')->useCurrent();
        });
        Schema::create('pagos', function (Blueprint $table) {
            $table->increments('id_pago'); $table->integer('id_solicitud'); $table->integer('id_cliente'); $table->decimal('monto', 10, 2); $table->string('comprobante_path', 500); $table->string('referencia', 255)->nullable(); $table->string('estado', 20)->default('pendiente'); $table->integer('id_revisor')->nullable(); $table->timestamp('fecha_revision')->nullable(); $table->timestamp('fecha_pago')->useCurrent();
        });
        Schema::create('notificaciones', function (Blueprint $table) {
            $table->increments('id_notificacion'); $table->integer('id_usuario'); $table->string('tipo', 60); $table->string('mensaje', 500); $table->json('datos')->nullable(); $table->timestamp('leido_at')->nullable(); $table->timestamp('fecha_creacion')->useCurrent();
        });
        Schema::create('llamadas', function (Blueprint $table) {
            $table->increments('id_llamada'); $table->unsignedInteger('id_solicitud')->nullable(); $table->unsignedInteger('id_cita')->nullable(); $table->unsignedInteger('id_iniciador'); $table->unsignedInteger('id_receptor');
            $table->string('estado', 20)->default('ringing'); $table->timestamp('iniciada_at')->useCurrent(); $table->timestamp('aceptada_at')->nullable(); $table->timestamp('conectada_at')->nullable();
            $table->timestamp('oferta_enviada_at')->nullable(); $table->timestamp('respuesta_enviada_at')->nullable();
            $table->timestamp('finalizada_at')->nullable(); $table->unsignedInteger('duracion_segundos')->default(0);
            $table->timestamp('latido_iniciador_at')->useCurrent(); $table->timestamp('latido_receptor_at')->nullable();
        });
        Schema::create('senales_llamada', function (Blueprint $table) {
            $table->bigIncrements('id_senal'); $table->unsignedInteger('id_llamada'); $table->unsignedInteger('id_emisor'); $table->unsignedInteger('id_receptor');
            $table->string('tipo', 24); $table->json('contenido'); $table->timestamp('creada_at')->useCurrent();
        });
        Schema::create('disponibilidad_abogado', function (Blueprint $table) {
            $table->increments('id_disponibilidad'); $table->integer('id_abogado'); $table->unsignedTinyInteger('dia_semana'); $table->time('hora_inicio'); $table->time('hora_fin'); $table->unsignedInteger('duracion_minutos')->default(60); $table->boolean('activo')->default(true); $table->timestamps();
        });
        Schema::create('citas', function (Blueprint $table) {
            $table->increments('id_cita'); $table->integer('id_cliente'); $table->integer('id_abogado'); $table->integer('id_solicitud')->nullable(); $table->dateTime('fecha_hora_inicio'); $table->dateTime('fecha_hora_fin');
            $table->dateTime('fecha_propuesta_inicio')->nullable(); $table->dateTime('fecha_propuesta_fin')->nullable(); $table->text('motivo'); $table->string('estado', 20)->default('pendiente'); $table->string('motivo_respuesta', 1000)->nullable(); $table->timestamps();
        });
    }

    protected function tearDown(): void
    {
        foreach ($this->temporaryUploads as $path) if (is_file($path)) unlink($path);
        parent::tearDown();
    }

    public function test_public_registration_creates_client_and_pending_lawyer_without_allowing_admin_role(): void
    {
        $this->postJson('/registro', [
            'nombre' => 'Ana', 'apellido' => 'Cliente', 'correo' => 'ana@example.test', 'telefono' => '70000000',
            'rol' => 'cliente', 'contrasena' => 'Password2026', 'contrasena_confirmation' => 'Password2026',
        ])->assertCreated();
        $this->assertDatabaseHas('clientes', ['id_usuario' => 1, 'telefono' => '70000000']);
        $this->assertTrue(Hash::check('Password2026', Usuario::find(1)->contrasena));

        $this->postJson('/registro', [
            'nombre' => 'Luis', 'apellido' => 'Abogado', 'correo' => 'luis@example.test', 'rol' => 'abogado',
            'matricula' => 'MAT-1', 'ciudad' => 'La Paz', 'contrasena' => 'Password2026', 'contrasena_confirmation' => 'Password2026',
        ])->assertCreated();
        $this->assertDatabaseHas('abogados', ['id_usuario' => 2, 'estado_aprobacion' => 'pendiente']);

        $this->postJson('/registro', [
            'nombre' => 'Admin', 'apellido' => 'No', 'correo' => 'admin@example.test', 'rol' => 'administrador',
            'contrasena' => 'Password2026', 'contrasena_confirmation' => 'Password2026',
        ])->assertUnprocessable();
        $this->postJson('/registro', [
            'nombre' => 'Bea', 'apellido' => 'Prueba', 'correo' => 'bea@example.test', 'rol' => 'cliente',
            'contrasena' => 'short', 'contrasena_confirmation' => 'different',
        ])->assertUnprocessable()->assertJsonValidationErrors(['contrasena']);
    }

    public function test_spanish_validation_and_utf8_http_responses(): void
    {
        config(['app.locale' => 'es', 'app.fallback_locale' => 'es']);
        $page = $this->get('/')->assertOk();
        $this->assertStringContainsString('charset=utf-8', strtolower((string) $page->headers->get('Content-Type')));
        $this->assertStringNotContainsString('lc-demo-banner', $page->getContent());
        $this->assertStringNotContainsString('Perfiles de prueba identificados', $page->getContent());
        $this->assertStringNotContainsString('datos ficticios', strtolower($page->getContent()));
        $this->get('/acceso')->assertOk();
        $this->get('/registro')->assertOk();
        $this->get('/panel/cliente')->assertRedirect('/acceso');
        $this->get('/login.php?next=perfil')->assertRedirect('/acceso?next=perfil');
        $this->post('/login.php', ['correo' => 'cliente@example.test'])->assertStatus(308)->assertRedirect('/acceso');
        $this->get('/panel-abogado.php')->assertRedirect('/panel/abogado');
        $this->get('/admin/dashboard.php')->assertRedirect('/administracion');
        $this->get('/perfil-abogado.php?id=42&origen=directorio')->assertRedirect('/abogados/42?origen=directorio');
        $this->get('/api-abogados.php/42')->assertRedirect('/api/abogados/42');

        $validation = $this->postJson('/registro', [])->assertUnprocessable();
        $this->assertStringContainsString('application/json', (string) $validation->headers->get('Content-Type'));
        $validation->assertJsonPath('errors.nombre.0', 'El campo nombre es obligatorio.');

        $this->getJson('/api/solicitudes')->assertUnauthorized()
            ->assertJsonPath('message', 'Tu sesión expiró. Inicia sesión nuevamente.');
    }

    public function test_service_request_completion_and_review_enforce_roles_and_ownership(): void
    {
        $lawyer = $this->usuario('abogado', 'lawyer@example.test');
        DB::table('abogados')->insert(['id_usuario' => $lawyer->id_usuario, 'numero_matricula' => 'MAT-2', 'ciudad' => 'Sucre', 'estado_aprobacion' => 'aprobado']);
        $lawyerId = (int) DB::table('abogados')->where('id_usuario', $lawyer->id_usuario)->value('id_abogado');
        $this->actingAs($lawyer)->postJson('/api/servicios', ['titulo' => 'Consulta', 'descripcion' => 'Asesoría inicial', 'precio_referencial' => '180.00'])->assertOk();
        $serviceId = (int) DB::table('servicios')->value('id_servicio');

        $client = $this->usuario('cliente', 'client@example.test');
        DB::table('clientes')->insert(['id_usuario' => $client->id_usuario, 'telefono' => '70000001']);
        $this->actingAs($client)->postJson('/api/solicitudes', ['id_servicio' => $serviceId, 'mensaje' => 'Necesito orientación'])->assertCreated();
        $requestId = (int) DB::table('solicitudes')->value('id_solicitud');
        $this->actingAs($client)->postJson('/api/solicitudes', ['id_servicio' => $serviceId, 'mensaje' => 'Solicitud repetida'])->assertUnprocessable();
        $this->actingAs($client)->getJson('/api/solicitudes?estado=aceptada')->assertOk()->assertJsonCount(0, 'solicitudes');

        $this->actingAs($client)->postJson('/api/resenas', ['id_solicitud' => $requestId, 'calificacion' => 5])->assertForbidden();
        $this->actingAs($lawyer)->patchJson('/api/solicitudes/'.$requestId, ['estado' => 'aceptada'])->assertOk();
        $this->actingAs($client)->getJson('/api/solicitudes?estado=aceptada')->assertOk()->assertJsonCount(1, 'solicitudes');
        $this->actingAs($lawyer)->patchJson('/api/solicitudes/'.$requestId, ['estado' => 'finalizada'])->assertOk();
        $this->actingAs($client)->postJson('/api/casos/'.$requestId.'/mensajes', ['contenido' => 'Mensaje después del cierre'])->assertUnprocessable();
        $this->actingAs($client)->getJson('/api/casos/'.$requestId.'/mensajes')->assertOk();
        $this->actingAs($client)->postJson('/api/resenas', ['id_solicitud' => $requestId, 'calificacion' => 5, 'comentario' => 'Atención clara'])->assertCreated();
        $this->actingAs($client)->postJson('/api/resenas', ['id_solicitud' => $requestId, 'calificacion' => 4])->assertUnprocessable();
        $this->assertDatabaseHas('resenas', ['id_solicitud' => $requestId, 'calificacion' => 5]);
    }

    public function test_appointments_respect_timezone_availability_overlaps_and_participant_permissions(): void
    {
        \Illuminate\Support\Carbon::setTestNow('2026-12-11 08:00:00');
        try {
            $lawyer = $this->usuario('abogado', 'agenda-lawyer@example.test');
            DB::table('abogados')->insert(['id_usuario' => $lawyer->id_usuario, 'numero_matricula' => 'MAT-AGENDA', 'ciudad' => 'La Paz', 'estado_aprobacion' => 'aprobado']);
            $lawyerId = (int) DB::table('abogados')->where('id_usuario', $lawyer->id_usuario)->value('id_abogado');
            $client = $this->usuario('cliente', 'agenda-client@example.test');
            DB::table('clientes')->insert(['id_usuario' => $client->id_usuario]);
            $clientId = (int) DB::table('clientes')->where('id_usuario', $client->id_usuario)->value('id_cliente');
            $other = $this->usuario('cliente', 'agenda-other@example.test');
            DB::table('clientes')->insert(['id_usuario' => $other->id_usuario]);
            $admin = $this->usuario('administrador', 'agenda-admin@example.test');

            $date = now('America/La_Paz')->addDays(7)->format('Y-m-d');
            $day = (int) now('America/La_Paz')->addDays(7)->dayOfWeekIso;
            DB::table('disponibilidad_abogado')->insert(['id_abogado' => $lawyerId, 'dia_semana' => $day, 'hora_inicio' => '09:00:00', 'hora_fin' => '12:00:00', 'duracion_minutos' => 30]);
            $this->actingAs($client)->getJson("/api/abogados/{$lawyerId}/citas/disponibilidad?fecha={$date}")->assertOk()->assertJsonPath('zona_horaria', 'America/La_Paz')->assertJsonCount(6, 'horarios')->assertJsonPath('horarios.0.duracion_minutos', 30);
            $this->actingAs($client)->postJson("/api/abogados/{$lawyerId}/citas", ['fecha' => $date, 'hora' => '09:00', 'duracion_minutos' => 30, 'motivo' => 'Consulta sobre un contrato'])->assertCreated()->assertJsonPath('estado', 'pendiente');
            $appointmentId = (int) DB::table('citas')->value('id_cita');
            $this->actingAs($other)->getJson('/api/citas')->assertOk()->assertJsonCount(0, 'citas');
            $this->actingAs($other)->patchJson('/api/citas/'.$appointmentId, ['accion' => 'cancelar'])->assertNotFound();
            $this->actingAs($other)->postJson("/api/abogados/{$lawyerId}/citas", ['fecha' => $date, 'hora' => '09:00', 'duracion_minutos' => 30, 'motivo' => 'Intento de duplicado'])->assertConflict();
            $this->actingAs($client)->postJson("/api/abogados/{$lawyerId}/citas", ['fecha' => $date, 'hora' => '09:15', 'duracion_minutos' => 30, 'motivo' => 'Horario no alineado'])->assertUnprocessable();
            $this->actingAs($client)->postJson("/api/abogados/{$lawyerId}/citas", ['fecha' => $date, 'hora' => '09:30', 'duracion_minutos' => 35, 'motivo' => 'Duración inválida'])->assertUnprocessable();
            $this->actingAs($lawyer)->patchJson('/api/citas/'.$appointmentId, ['accion' => 'confirmar'])->assertOk();
            $adminAppointments = $this->actingAs($admin)->getJson('/api/admin/citas')->assertOk()->assertJsonMissing(['motivo' => 'Consulta sobre un contrato']);
            $adminAppointments->assertJsonPath('citas.data.0.cliente_nombre', $client->nombre)->assertJsonPath('citas.data.0.abogado_nombre', $lawyer->nombre);
            $this->actingAs($client)->postJson('/api/citas/'.$appointmentId.'/llamadas')->assertCreated();
            $this->assertDatabaseHas('llamadas', ['id_cita' => $appointmentId, 'estado' => 'ringing']);
            $this->actingAs($other)->postJson('/api/citas/'.$appointmentId.'/llamadas')->assertNotFound();
            $next = $this->actingAs($client)->postJson("/api/abogados/{$lawyerId}/citas", ['fecha' => $date, 'hora' => '09:30', 'duracion_minutos' => 30, 'motivo' => 'Seguimiento de una consulta'])->assertCreated();
            $nextId = (int) $next->json('id_cita');
            $this->actingAs($lawyer)->patchJson('/api/citas/'.$nextId, ['accion' => 'proponer', 'fecha' => $date, 'hora' => '10:00'])->assertOk()->assertJsonPath('estado', 'propuesta');
            $this->actingAs($client)->patchJson('/api/citas/'.$nextId, ['accion' => 'aceptar_propuesta'])->assertOk()->assertJsonPath('estado', 'confirmada');
            $this->assertDatabaseHas('citas', ['id_cita' => $nextId, 'estado' => 'confirmada', 'fecha_hora_inicio' => $date.' 10:00:00', 'fecha_hora_fin' => $date.' 10:30:00']);
            $this->actingAs($client)->patchJson('/api/citas/'.$nextId, ['accion' => 'cancelar', 'motivo' => 'Cambio de agenda'])->assertOk()->assertJsonPath('estado', 'cancelada');
            $third = $this->actingAs($client)->postJson("/api/abogados/{$lawyerId}/citas", ['fecha' => $date, 'hora' => '10:30', 'duracion_minutos' => 30, 'motivo' => 'Consulta de seguimiento'])->assertCreated()->json('id_cita');
            $this->actingAs($lawyer)->patchJson('/api/citas/'.$third, ['accion' => 'cancelar', 'motivo' => 'No podré atender en ese horario'])->assertOk()->assertJsonPath('estado', 'cancelada');
            $fourth = $this->actingAs($client)->postJson("/api/abogados/{$lawyerId}/citas", ['fecha' => $date, 'hora' => '11:00', 'duracion_minutos' => 30, 'motivo' => 'Consulta para administración'])->assertCreated()->json('id_cita');
            $this->actingAs($admin)->patchJson('/api/admin/citas/'.$fourth, ['motivo' => 'Ajuste de agenda solicitado'])->assertOk();
            $this->assertDatabaseHas('acciones_admin', ['entidad_tipo' => 'cita', 'entidad_id' => $fourth, 'motivo' => 'Ajuste de agenda solicitado']);
            $this->actingAs($client)->getJson('/api/admin/citas')->assertForbidden();
            $adminFiltered = $this->actingAs($admin)->getJson('/api/admin/citas?cliente=agenda-client&abogado=agenda-lawyer&estado=confirmada')->assertOk()->assertJsonCount(1, 'citas.data');
            $adminFiltered->assertJsonPath('estadisticas.total', 4)->assertJsonMissing(['motivo' => 'Consulta sobre un contrato']);
            $this->actingAs($client)->postJson("/api/abogados/{$lawyerId}/citas", ['fecha' => now('America/La_Paz')->subDay()->format('Y-m-d'), 'hora' => '09:00', 'motivo' => 'Fecha pasada'])->assertUnprocessable();
            $this->actingAs($client)->getJson('/api/notificaciones')->assertOk()->assertJsonFragment(['url' => '/panel/cliente?tab=citas&cita='.$appointmentId]);
        } finally { \Illuminate\Support\Carbon::setTestNow(); }
    }

    public function test_client_can_view_and_update_only_their_own_personal_profile(): void
    {
        $client = $this->usuario('cliente', 'cliente-perfil@example.test');
        DB::table('clientes')->insert(['id_usuario' => $client->id_usuario, 'telefono' => '70000000', 'direccion' => 'Calle 1']);

        $this->actingAs($client)->getJson('/api/cliente/perfil')->assertOk()
            ->assertJsonPath('perfil.correo', 'cliente-perfil@example.test')
            ->assertJsonPath('perfil.direccion', 'Calle 1');
        $this->actingAs($client)->putJson('/api/cliente/perfil', [
            'nombre' => 'Lucía', 'apellido' => 'Mamani', 'correo' => 'lucia@example.test',
            'telefono' => '+591 70000001', 'direccion' => 'Av. Central 10',
        ])->assertOk();
        $this->assertDatabaseHas('usuarios', ['id_usuario' => $client->id_usuario, 'nombre' => 'Lucía', 'correo' => 'lucia@example.test']);
        $this->assertDatabaseHas('clientes', ['id_usuario' => $client->id_usuario, 'telefono' => '+591 70000001', 'direccion' => 'Av. Central 10']);
        $this->actingAs($client)->putJson('/api/cliente/perfil', [
            'nombre' => 'Lucía', 'apellido' => 'Mamani', 'correo' => 'lucia@example.test', 'telefono' => 'no es teléfono',
        ])->assertUnprocessable()->assertJsonValidationErrors(['telefono']);

        $lawyer = $this->usuario('abogado', 'perfil-abogado@example.test');
        $this->actingAs($lawyer)->getJson('/api/cliente/perfil')->assertForbidden();
    }

    public function test_lawyer_can_manage_specialty_associations_and_the_public_profile_uses_them(): void
    {
        $lawyer = $this->usuario('abogado', 'especialista@example.test');
        DB::table('abogados')->insert(['id_usuario' => $lawyer->id_usuario, 'numero_matricula' => 'MAT-10', 'ciudad' => 'Cochabamba', 'estado_aprobacion' => 'aprobado']);
        $lawyerId = (int) DB::table('abogados')->where('id_usuario', $lawyer->id_usuario)->value('id_abogado');
        $civil = DB::table('especialidades')->insertGetId(['nombre' => 'Derecho Civil', 'estado' => 'activo']);
        $laboral = DB::table('especialidades')->insertGetId(['nombre' => 'Derecho Laboral', 'estado' => 'activo']);

        $this->actingAs($lawyer)->putJson('/api/abogado/perfil', [
            'numero_matricula' => 'MAT-10', 'descripcion' => 'Perfil actualizado', 'experiencia_anios' => 8,
            'ciudad' => 'Cochabamba', 'telefono_profesional' => '70000000', 'especialidades' => [$civil, $laboral],
        ])->assertOk();
        $this->assertDatabaseHas('abogado_especialidad', ['id_abogado' => $lawyerId, 'id_especialidad' => $civil]);
        $this->actingAs($lawyer)->putJson('/api/abogado/perfil', [
            'numero_matricula' => 'MAT-10', 'descripcion' => 'Perfil actualizado', 'experiencia_anios' => 8,
            'ciudad' => 'Cochabamba', 'telefono_profesional' => '70000000', 'especialidades' => [$laboral],
        ])->assertOk();
        $this->assertDatabaseMissing('abogado_especialidad', ['id_abogado' => $lawyerId, 'id_especialidad' => $civil]);
        $this->assertDatabaseHas('abogado_especialidad', ['id_abogado' => $lawyerId, 'id_especialidad' => $laboral]);
        DB::table('disponibilidad_abogado')->insert(['id_abogado' => $lawyerId, 'dia_semana' => 2, 'hora_inicio' => '09:00:00', 'hora_fin' => '12:00:00']);
        $this->getJson('/api/abogados/'.$lawyerId)->assertOk()
            ->assertJsonPath('abogado.especialidades.0', 'Derecho Laboral')
            ->assertJsonPath('abogado.disponibilidad.0.dia', 'Martes')
            ->assertJsonPath('abogado.disponibilidad.0.zona_horaria', 'Bolivia (UTC−4)')
            ->assertJsonPath('abogado.descripcion', 'Perfil actualizado');
        $this->actingAs($lawyer)->getJson('/api/abogado/perfil')->assertOk()
            ->assertJsonPath('especialidades_seleccionadas.0.id_especialidad', $laboral);
    }

    public function test_professional_documents_remain_private_to_the_owner(): void
    {
        Storage::fake('private');
        $lawyer = $this->usuario('abogado', 'documentos@example.test');
        DB::table('abogados')->insert(['id_usuario' => $lawyer->id_usuario, 'numero_matricula' => 'MAT-DOC', 'ciudad' => 'La Paz']);
        $lawyerId = (int) DB::table('abogados')->where('id_usuario', $lawyer->id_usuario)->value('id_abogado');
        $this->actingAs($lawyer)->post('/api/abogado/documentos', [
            'tipo_documento' => 'Matrícula', 'archivo' => $this->png('matricula.png'),
        ])->assertCreated();
        $document = DB::table('documentos_abogado')->first();
        Storage::disk('private')->assertExists($document->ruta_archivo);
        $this->actingAs($lawyer)->get('/api/abogado/documentos/'.$document->id_documento)->assertOk();

        $anotherLawyer = $this->usuario('abogado', 'otro-documento@example.test');
        DB::table('abogados')->insert(['id_usuario' => $anotherLawyer->id_usuario, 'numero_matricula' => 'MAT-DOC-2', 'ciudad' => 'Oruro']);
        $this->actingAs($anotherLawyer)->get('/api/abogado/documentos/'.$document->id_documento)->assertNotFound();
        $this->actingAs($lawyer)->getJson('/api/abogado/perfil')->assertOk()->assertJsonPath('documentos.0.id_documento', $document->id_documento);
        $this->assertSame($lawyerId, (int) $document->id_abogado);
    }

    public function test_directory_filters_active_approved_lawyers_and_returns_dynamic_filter_options(): void
    {
        $approved = $this->usuario('abogado', 'abogado.stage51@example.test');
        DB::table('abogados')->insert(['id_usuario' => $approved->id_usuario, 'numero_matricula' => 'MAT-11', 'ciudad' => 'Tarija', 'experiencia_anios' => 5, 'estado_aprobacion' => 'aprobado']);
        $lawyerId = (int) DB::table('abogados')->where('id_usuario', $approved->id_usuario)->value('id_abogado');
        $specialtyId = DB::table('especialidades')->insertGetId(['nombre' => 'Derecho Laboral', 'estado' => 'activo']);
        DB::table('abogado_especialidad')->insert(['id_abogado' => $lawyerId, 'id_especialidad' => $specialtyId]);
        $pending = $this->usuario('abogado', 'directorio-pendiente@example.test');
        DB::table('abogados')->insert(['id_usuario' => $pending->id_usuario, 'numero_matricula' => 'MAT-12', 'ciudad' => 'Tarija', 'estado_aprobacion' => 'pendiente']);
        $disabled = $this->usuario('abogado', 'directorio-inactivo@example.test');
        DB::table('usuarios')->where('id_usuario', $disabled->id_usuario)->update(['estado' => 'inactivo']);
        DB::table('abogados')->insert(['id_usuario' => $disabled->id_usuario, 'numero_matricula' => 'MAT-13', 'ciudad' => 'Tarija', 'estado_aprobacion' => 'aprobado']);

        $this->getJson('/api/abogados?ciudad=Tar&experiencia_min=3&especialidad_id='.$specialtyId)->assertOk()
            ->assertJsonCount(1, 'abogados')->assertJsonPath('abogados.0.id_abogado', $lawyerId)
            ->assertJsonPath('abogados.0.es_demo', true)
            ->assertJsonPath('filtros.especialidades.0.nombre', 'Derecho Laboral')
            ->assertJsonPath('filtros.ciudades.0', 'Tarija');
        $this->getJson('/api/abogados/'.$lawyerId)->assertOk()->assertJsonPath('abogado.es_demo', true);
    }

    public function test_lawyer_can_edit_owned_services_without_changing_the_qr_payment_flow(): void
    {
        $lawyer = $this->usuario('abogado', 'servicios-edicion@example.test');
        DB::table('abogados')->insert(['id_usuario' => $lawyer->id_usuario, 'numero_matricula' => 'MAT-S', 'ciudad' => 'Potosí', 'estado_aprobacion' => 'aprobado']);
        $lawyerId = (int) DB::table('abogados')->where('id_usuario', $lawyer->id_usuario)->value('id_abogado');
        $serviceId = DB::table('servicios')->insertGetId([
            'id_abogado' => $lawyerId, 'titulo' => 'Consulta anterior', 'descripcion' => 'Descripción anterior', 'precio_referencial' => '50.00', 'estado' => 'activo',
        ]);
        $this->actingAs($lawyer)->putJson('/api/servicios/'.$serviceId, [
            'titulo' => 'Consulta actualizada', 'descripcion' => 'Descripción actualizada', 'precio_referencial' => '75.00', 'estado' => 'activo',
        ])->assertOk();
        $this->assertDatabaseHas('servicios', ['id_servicio' => $serviceId, 'titulo' => 'Consulta actualizada', 'precio_referencial' => '75.00']);

        $other = $this->usuario('abogado', 'servicios-otro@example.test');
        DB::table('abogados')->insert(['id_usuario' => $other->id_usuario, 'numero_matricula' => 'MAT-S2', 'ciudad' => 'Oruro', 'estado_aprobacion' => 'aprobado']);
        $this->actingAs($other)->putJson('/api/servicios/'.$serviceId, [
            'titulo' => 'Intento ajeno', 'descripcion' => 'No debe guardarse', 'estado' => 'activo',
        ])->assertNotFound();
        $this->assertDatabaseHas('servicios', ['id_servicio' => $serviceId, 'titulo' => 'Consulta actualizada']);
    }

    public function test_qr_installments_confirmations_and_balance_use_only_confirmed_payments(): void
    {
        Storage::fake('private');
        $lawyer = $this->usuario('abogado', 'pay-lawyer@example.test');
        DB::table('abogados')->insert(['id_usuario' => $lawyer->id_usuario, 'numero_matricula' => 'MAT-3', 'ciudad' => 'La Paz', 'estado_aprobacion' => 'aprobado', 'qr_pago_path' => 'pagos-qr/1/qr.png']);
        $lawyerId = (int) DB::table('abogados')->where('id_usuario', $lawyer->id_usuario)->value('id_abogado');
        $serviceId = DB::table('servicios')->insertGetId(['id_abogado' => $lawyerId, 'titulo' => 'Caso', 'descripcion' => 'Asesoría', 'estado' => 'activo']);
        $client = $this->usuario('cliente', 'pay-client@example.test');
        $clientId = DB::table('clientes')->insertGetId(['id_usuario' => $client->id_usuario]);
        $caseId = DB::table('solicitudes')->insertGetId(['id_cliente' => $clientId, 'id_servicio' => $serviceId, 'estado' => 'aceptada', 'monto_acordado' => '180.00']);

        $this->actingAs($lawyer)->post('/api/abogado/qr', ['qr' => $this->png('qr.png')])->assertOk();
        $qrPath = DB::table('abogados')->where('id_abogado', $lawyerId)->value('qr_pago_path');
        Storage::disk('private')->assertExists($qrPath);
        $this->actingAs($client)->get('/api/casos/'.$caseId.'/qr')->assertOk()->assertHeader('Content-Type', 'image/png');

        $this->actingAs($client)->post('/api/casos/'.$caseId.'/pagos', ['monto' => '80.00', 'comprobante' => $this->png('proof.png')])->assertCreated();
        $this->actingAs($lawyer)->getJson('/api/casos/'.$caseId.'/pagos')->assertOk()->assertJsonPath('saldo', '180.00');
        $payment = (int) DB::table('pagos')->value('id_pago');
        $this->actingAs($lawyer)->patchJson('/api/casos/'.$caseId.'/pagos/'.$payment, ['estado' => 'confirmado'])->assertOk();
        $this->actingAs($lawyer)->getJson('/api/casos/'.$caseId.'/pagos')->assertJsonPath('pagado', '80.00')->assertJsonPath('saldo', '100.00');

        $this->actingAs($client)->post('/api/casos/'.$caseId.'/pagos', ['monto' => '50.00', 'comprobante' => $this->png('proof2.png')])->assertCreated();
        $second = (int) DB::table('pagos')->orderByDesc('id_pago')->value('id_pago');
        $this->actingAs($lawyer)->patchJson('/api/casos/'.$caseId.'/pagos/'.$second, ['estado' => 'confirmado'])->assertOk();
        $this->actingAs($client)->post('/api/casos/'.$caseId.'/pagos', ['monto' => '50.00', 'comprobante' => $this->png('proof3.png')])->assertCreated();
        $third = (int) DB::table('pagos')->orderByDesc('id_pago')->value('id_pago');
        $this->actingAs($lawyer)->patchJson('/api/casos/'.$caseId.'/pagos/'.$third, ['estado' => 'confirmado'])->assertOk();
        $this->actingAs($client)->getJson('/api/casos/'.$caseId.'/pagos')->assertJsonPath('pagado', '180.00')->assertJsonPath('saldo', '0.00');
        $this->assertDatabaseHas('notificaciones', ['id_usuario' => $client->id_usuario, 'tipo' => 'pago_confirmado']);
    }

    public function test_private_chat_image_is_only_available_to_case_participants(): void
    {
        Storage::fake('private');
        $lawyer = $this->usuario('abogado', 'chat-lawyer@example.test');
        DB::table('abogados')->insert(['id_usuario' => $lawyer->id_usuario, 'numero_matricula' => 'MAT-4', 'ciudad' => 'Tarija', 'estado_aprobacion' => 'aprobado']);
        $lawyerId = (int) DB::table('abogados')->where('id_usuario', $lawyer->id_usuario)->value('id_abogado');
        $serviceId = DB::table('servicios')->insertGetId(['id_abogado' => $lawyerId, 'titulo' => 'Caso', 'descripcion' => 'Asesoría']);
        $client = $this->usuario('cliente', 'chat-client@example.test');
        $clientId = DB::table('clientes')->insertGetId(['id_usuario' => $client->id_usuario]);
        $caseId = DB::table('solicitudes')->insertGetId(['id_cliente' => $clientId, 'id_servicio' => $serviceId, 'estado' => 'aceptada']);

        $this->actingAs($client)->post('/api/casos/'.$caseId.'/mensajes', ['contenido' => 'Adjunto el documento', 'imagen' => $this->png('evidence.png')])->assertCreated();
        $message = (int) DB::table('mensajes')->value('id_mensaje');
        $this->actingAs($lawyer)->get('/api/casos/'.$caseId.'/mensajes/'.$message.'/archivo')->assertOk();
        $outsider = $this->usuario('cliente', 'outsider@example.test');
        DB::table('clientes')->insert(['id_usuario' => $outsider->id_usuario]);
        $this->actingAs($outsider)->get('/api/casos/'.$caseId.'/mensajes')->assertNotFound();
    }

    public function test_private_chat_supports_documents_polling_read_receipts_and_finalized_read_only(): void
    {
        Storage::fake('private');
        $lawyer = $this->usuario('abogado', 'chat-doc-lawyer@example.test');
        DB::table('abogados')->insert(['id_usuario' => $lawyer->id_usuario, 'numero_matricula' => 'MAT-CD', 'ciudad' => 'La Paz', 'estado_aprobacion' => 'aprobado']);
        $lawyerId = (int) DB::table('abogados')->where('id_usuario', $lawyer->id_usuario)->value('id_abogado');
        $serviceId = DB::table('servicios')->insertGetId(['id_abogado' => $lawyerId, 'titulo' => 'Caso', 'descripcion' => 'Asesoría']);
        $client = $this->usuario('cliente', 'chat-doc-client@example.test');
        $clientId = DB::table('clientes')->insertGetId(['id_usuario' => $client->id_usuario]);
        $caseId = DB::table('solicitudes')->insertGetId(['id_cliente' => $clientId, 'id_servicio' => $serviceId, 'estado' => 'aceptada']);

        $this->actingAs($client)->post('/api/casos/'.$caseId.'/mensajes', ['archivo' => $this->pdf('informe.pdf')])->assertCreated();
        $message = DB::table('mensajes')->first();
        $this->assertSame('documento', $message->tipo);
        $this->assertSame('informe.pdf', $message->nombre_archivo);
        Storage::disk('private')->assertExists($message->archivo_path);
        $this->actingAs($lawyer)->get('/api/casos/'.$caseId.'/mensajes/'.$message->id_mensaje.'/archivo')->assertOk()
            ->assertHeader('Content-Disposition', 'attachment; filename=informe.pdf');
        $this->actingAs($client)->post('/api/casos/'.$caseId.'/mensajes', ['archivo' => $this->docx('escrito.docx')])->assertCreated();
        $word = DB::table('mensajes')->where('tipo', 'documento')->orderByDesc('id_mensaje')->first();
        $this->assertSame('escrito.docx', $word->nombre_archivo);
        Storage::disk('private')->assertExists($word->archivo_path);
        $this->actingAs($client)->postJson('/api/casos/'.$caseId.'/mensajes', ['archivo' => $this->png('falso.pdf')])
            ->assertUnprocessable()->assertJsonValidationErrors(['archivo']);

        $newMessage = $this->actingAs($lawyer)->postJson('/api/casos/'.$caseId.'/mensajes', ['contenido' => 'Revisaré el informe'])->assertCreated()->json('id_mensaje');
        $this->actingAs($client)->getJson('/api/casos/'.$caseId.'/mensajes?after='.$word->id_mensaje)->assertOk()
            ->assertJsonCount(1, 'mensajes')->assertJsonPath('mensajes.0.id_mensaje', $newMessage)->assertJsonPath('no_leidos', 1);
        $this->actingAs($client)->postJson('/api/casos/'.$caseId.'/mensajes/leidos')->assertOk();
        $this->assertNotNull(DB::table('mensajes')->where('id_mensaje', $newMessage)->value('leido_at'));

        $outsider = $this->usuario('cliente', 'chat-doc-outsider@example.test');
        DB::table('clientes')->insert(['id_usuario' => $outsider->id_usuario]);
        $this->actingAs($outsider)->get('/api/casos/'.$caseId.'/mensajes/'.$message->id_mensaje.'/archivo')->assertNotFound();
        $this->actingAs($lawyer)->patchJson('/api/solicitudes/'.$caseId, ['estado' => 'finalizada'])->assertOk();
        $this->actingAs($client)->postJson('/api/casos/'.$caseId.'/mensajes', ['contenido' => 'Ya finalizó'])->assertUnprocessable();
        $this->actingAs($client)->get('/api/casos/'.$caseId.'/mensajes/'.$message->id_mensaje.'/archivo')->assertOk();
        $this->assertDatabaseHas('notificaciones', ['id_usuario' => $lawyer->id_usuario, 'tipo' => 'documento_recibido']);
    }

    public function test_notifications_are_private_markable_and_link_to_the_case(): void
    {
        $client = $this->usuario('cliente', 'notices-client@example.test');
        $caseId = 77;
        $noticeId = DB::table('notificaciones')->insertGetId([
            'id_usuario' => $client->id_usuario, 'tipo' => 'mensaje_nuevo', 'mensaje' => 'Tienes un mensaje nuevo.',
            'datos' => json_encode(['id_solicitud' => $caseId]),
        ]);
        $other = $this->usuario('cliente', 'notices-other@example.test');
        $this->actingAs($client)->getJson('/api/notificaciones')->assertOk()
            ->assertJsonPath('no_leidas', 1)->assertJsonPath('notificaciones.0.url', '/panel/cliente?caso='.$caseId);
        $this->actingAs($other)->postJson('/api/notificaciones/'.$noticeId.'/leer')->assertNotFound();
        $this->actingAs($client)->postJson('/api/notificaciones/'.$noticeId.'/leer')->assertOk()->assertJsonPath('no_leidas', 0);
        $this->assertNotNull(DB::table('notificaciones')->where('id_notificacion', $noticeId)->value('leido_at'));
        DB::table('notificaciones')->insert([
            'id_usuario' => $client->id_usuario, 'tipo' => 'solicitud_aceptada', 'mensaje' => 'Caso aceptado.',
            'datos' => json_encode(['id_solicitud' => $caseId + 1]),
        ]);
        $this->actingAs($client)->postJson('/api/notificaciones/leer-todas')->assertOk()->assertJsonPath('no_leidas', 0);
        $this->assertSame(0, DB::table('notificaciones')->where('id_usuario', $client->id_usuario)->whereNull('leido_at')->count());
    }

    public function test_chat_removes_uploaded_file_when_notification_recording_fails(): void
    {
        Storage::fake('private');
        $lawyer = $this->usuario('abogado', 'orphan-lawyer@example.test');
        DB::table('abogados')->insert(['id_usuario' => $lawyer->id_usuario, 'numero_matricula' => 'MAT-O', 'ciudad' => 'Sucre', 'estado_aprobacion' => 'aprobado']);
        $lawyerId = (int) DB::table('abogados')->where('id_usuario', $lawyer->id_usuario)->value('id_abogado');
        $serviceId = DB::table('servicios')->insertGetId(['id_abogado' => $lawyerId, 'titulo' => 'Caso', 'descripcion' => 'Asesoría']);
        $client = $this->usuario('cliente', 'orphan-client@example.test');
        $clientId = DB::table('clientes')->insertGetId(['id_usuario' => $client->id_usuario]);
        $caseId = DB::table('solicitudes')->insertGetId(['id_cliente' => $clientId, 'id_servicio' => $serviceId, 'estado' => 'aceptada']);
        DB::unprepared("CREATE TRIGGER fail_notification_insert BEFORE INSERT ON notificaciones BEGIN SELECT RAISE(FAIL, 'simulated notification storage error'); END;");

        $this->actingAs($client)->post('/api/casos/'.$caseId.'/mensajes', ['archivo' => $this->pdf('orphan.pdf')])->assertServerError();
        $this->assertSame(0, DB::table('mensajes')->where('id_solicitud', $caseId)->count());
        $this->assertSame([], Storage::disk('private')->allFiles());
    }

    public function test_voice_call_signaling_is_authenticated_validated_and_private_to_case_members(): void
    {
        $lawyer = $this->usuario('abogado', 'voice-lawyer@example.test');
        DB::table('abogados')->insert(['id_usuario' => $lawyer->id_usuario, 'numero_matricula' => 'MAT-V1', 'ciudad' => 'La Paz', 'estado_aprobacion' => 'aprobado']);
        $lawyerId = (int) DB::table('abogados')->where('id_usuario', $lawyer->id_usuario)->value('id_abogado');
        $serviceId = DB::table('servicios')->insertGetId(['id_abogado' => $lawyerId, 'titulo' => 'Consulta', 'descripcion' => 'Asesoría']);
        $client = $this->usuario('cliente', 'voice-client@example.test');
        $clientId = DB::table('clientes')->insertGetId(['id_usuario' => $client->id_usuario]);
        $caseId = DB::table('solicitudes')->insertGetId(['id_cliente' => $clientId, 'id_servicio' => $serviceId, 'estado' => 'aceptada']);
        $outsider = $this->usuario('cliente', 'voice-outsider@example.test');
        DB::table('clientes')->insert(['id_usuario' => $outsider->id_usuario]);

        $this->postJson('/api/casos/'.$caseId.'/llamadas')->assertUnauthorized();
        $administrator = $this->usuario('administrador', 'voice-admin@example.test');
        $this->actingAs($administrator)->postJson('/api/casos/'.$caseId.'/llamadas')->assertNotFound();
        $createdCall = $this->actingAs($client)->postJson('/api/casos/'.$caseId.'/llamadas')->assertCreated();
        $callId = $createdCall->json('llamada.id_llamada');
        $this->assertStringEndsWith('+00:00', $createdCall->json('llamada.iniciada_at'));
        $this->assertDatabaseHas('llamadas', ['id_llamada' => $callId, 'estado' => 'ringing', 'id_iniciador' => $client->id_usuario, 'id_receptor' => $lawyer->id_usuario]);
        $this->assertDatabaseHas('notificaciones', ['id_usuario' => $lawyer->id_usuario, 'tipo' => 'llamada_entrante']);
        $this->actingAs($lawyer)->getJson('/api/notificaciones')->assertOk()
            ->assertJsonPath('notificaciones.0.url', '/panel/abogado?caso='.$caseId.'&llamada='.$callId);
        $this->actingAs($lawyer)->postJson('/api/casos/'.$caseId.'/llamadas')->assertConflict();
        $this->actingAs($outsider)->postJson('/api/casos/'.$caseId.'/llamadas')->assertNotFound();
        $this->actingAs($outsider)->getJson('/api/llamadas/entrantes')->assertOk()->assertJsonCount(0, 'entrantes');
        $this->actingAs($lawyer)->getJson('/api/llamadas/entrantes')->assertOk()->assertJsonPath('entrantes.0.id_llamada', $callId);
        $this->actingAs($outsider)->postJson('/api/llamadas/'.$callId.'/aceptar')->assertNotFound();
        $this->actingAs($lawyer)->postJson('/api/llamadas/'.$callId.'/aceptar')->assertOk()->assertJsonPath('llamada.estado', 'accepted');

        config(['webrtc.stun_urls' => ['stun:stun.example.test:3478'], 'webrtc.turn_urls' => ['turn:turn.example.test:3478?transport=udp'], 'webrtc.turn_shared_secret' => 'isolated-test-secret']);
        $ice = $this->actingAs($client)->getJson('/api/llamadas/'.$callId.'/configuracion-ice')->assertOk()->assertJsonPath('turnAvailable', true);
        $this->assertSame((string) (now()->timestamp + 3600).':lc-'.$client->id_usuario, $ice->json('iceServers.1.username'));
        $expectedCredential = base64_encode(hash_hmac('sha1', $ice->json('iceServers.1.username'), 'isolated-test-secret', true));
        $this->assertSame($expectedCredential, $ice->json('iceServers.1.credential'));

        $offer = ['type' => 'offer', 'sdp' => "v=0\r\no=- 1 1 IN IP4 127.0.0.1\r\ns=LegalConecta\r\nt=0 0\r\nm=audio 9 UDP/TLS/RTP/SAVPF 111 126 13 8\r\na=rtpmap:111 opus/48000/2\r\na=fmtp:111 minptime=10;useinbandfec=1\r\na=rtpmap:126 telephone-event/8000\r\na=fmtp:126 0-16\r\na=rtpmap:13 CN/8000\r\na=rtpmap:8 PCMA/8000\r\n"];
        $signalId = $this->actingAs($client)->postJson('/api/llamadas/'.$callId.'/senales', ['tipo' => 'offer', 'contenido' => $offer])->assertCreated()->json('id_senal');
        $receivedOffer = $this->actingAs($lawyer)->getJson('/api/llamadas/'.$callId.'/senales?after=0')->assertOk()
            ->assertJsonPath('senales.0.id_senal', $signalId)->assertJsonPath('senales.0.contenido.type', 'offer');
        $this->assertStringNotContainsString('telephone-event', $receivedOffer->json('senales.0.contenido.sdp'));
        $this->assertStringNotContainsString('CN/8000', $receivedOffer->json('senales.0.contenido.sdp'));
        $this->assertStringNotContainsString('PCMA/8000', $receivedOffer->json('senales.0.contenido.sdp'));
        $this->assertStringNotContainsString('a=fmtp:', $receivedOffer->json('senales.0.contenido.sdp'));
        $this->assertStringContainsString('m=audio 9 UDP/TLS/RTP/SAVPF 111', $receivedOffer->json('senales.0.contenido.sdp'));
        $this->actingAs($outsider)->getJson('/api/llamadas/'.$callId.'/senales')->assertNotFound();
        $this->actingAs($lawyer)->postJson('/api/llamadas/'.$callId.'/senales/confirmar', ['ids' => [$signalId]])->assertOk();
        $this->actingAs($lawyer)->postJson('/api/llamadas/'.$callId.'/senales', ['tipo' => 'answer', 'contenido' => ['type' => 'answer', 'sdp' => $offer['sdp']]])->assertCreated();
        $this->actingAs($client)->postJson('/api/llamadas/'.$callId.'/senales', ['tipo' => 'answer', 'contenido' => ['type' => 'answer', 'sdp' => $offer['sdp']]])->assertForbidden();
        $this->actingAs($outsider)->postJson('/api/llamadas/'.$callId.'/senales', ['tipo' => 'ice-candidate', 'contenido' => ['candidate' => 'candidate:1 1 UDP 1 127.0.0.1 1234 typ host']])->assertNotFound();
        $this->actingAs($outsider)->getJson('/api/llamadas/'.$callId.'/configuracion-ice')->assertNotFound();
        $this->actingAs($lawyer)->postJson('/api/llamadas/'.$callId.'/senales', ['tipo' => 'offer', 'contenido' => ['type' => 'offer', 'sdp' => 'invalid role']])->assertForbidden();
        $this->actingAs($client)->postJson('/api/llamadas/'.$callId.'/conectada')->assertOk();
        $this->travel(4)->seconds();
        $this->actingAs($lawyer)->patchJson('/api/solicitudes/'.$caseId, ['estado' => 'finalizada'])->assertUnprocessable();
        $this->actingAs($client)->postJson('/api/llamadas/'.$callId.'/finalizar')->assertOk();
        $this->assertDatabaseHas('llamadas', ['id_llamada' => $callId, 'estado' => 'ended']);
        $this->assertGreaterThanOrEqual(3, (int) DB::table('llamadas')->where('id_llamada', $callId)->value('duracion_segundos'));
        $this->assertSame(0, DB::table('senales_llamada')->where('id_llamada', $callId)->count());
        $this->actingAs($client)->getJson('/api/casos/'.$caseId.'/llamadas')->assertOk()->assertJsonPath('llamadas.0.estado', 'ended');

        $reverseCallId = $this->actingAs($lawyer)->postJson('/api/casos/'.$caseId.'/llamadas')->assertCreated()->json('llamada.id_llamada');
        $this->actingAs($client)->getJson('/api/llamadas/entrantes')->assertOk()->assertJsonPath('entrantes.0.id_llamada', $reverseCallId);
        $this->actingAs($client)->postJson('/api/llamadas/'.$reverseCallId.'/aceptar')->assertOk();
        $this->actingAs($lawyer)->postJson('/api/llamadas/'.$reverseCallId.'/finalizar')->assertOk();
        $this->assertDatabaseHas('llamadas', ['id_llamada' => $reverseCallId, 'id_iniciador' => $lawyer->id_usuario, 'id_receptor' => $client->id_usuario, 'estado' => 'ended']);

        DB::table('solicitudes')->where('id_solicitud', $caseId)->update(['estado' => 'finalizada']);
        $this->actingAs($client)->postJson('/api/casos/'.$caseId.'/llamadas')->assertNotFound();
        $this->actingAs($client)->getJson('/api/casos/'.$caseId.'/llamadas')->assertOk();
    }

    public function test_voice_calls_can_be_rejected_cancelled_and_expire_as_missed(): void
    {
        config(['webrtc.ring_timeout_seconds' => 30]);
        $lawyer = $this->usuario('abogado', 'voice-state-lawyer@example.test');
        DB::table('abogados')->insert(['id_usuario' => $lawyer->id_usuario, 'numero_matricula' => 'MAT-V2', 'ciudad' => 'Oruro', 'estado_aprobacion' => 'aprobado']);
        $lawyerId = (int) DB::table('abogados')->where('id_usuario', $lawyer->id_usuario)->value('id_abogado');
        $serviceId = DB::table('servicios')->insertGetId(['id_abogado' => $lawyerId, 'titulo' => 'Consulta', 'descripcion' => 'Asesoría']);
        $client = $this->usuario('cliente', 'voice-state-client@example.test');
        $clientId = DB::table('clientes')->insertGetId(['id_usuario' => $client->id_usuario]);
        $caseId = DB::table('solicitudes')->insertGetId(['id_cliente' => $clientId, 'id_servicio' => $serviceId, 'estado' => 'aceptada']);

        $rejected = $this->actingAs($client)->postJson('/api/casos/'.$caseId.'/llamadas')->assertCreated()->json('llamada.id_llamada');
        $this->actingAs($lawyer)->postJson('/api/llamadas/'.$rejected.'/rechazar')->assertOk();
        $this->assertDatabaseHas('llamadas', ['id_llamada' => $rejected, 'estado' => 'rejected']);
        $this->assertDatabaseHas('notificaciones', ['id_usuario' => $client->id_usuario, 'tipo' => 'llamada_rechazada']);

        $cancelled = $this->actingAs($client)->postJson('/api/casos/'.$caseId.'/llamadas')->assertCreated()->json('llamada.id_llamada');
        $this->actingAs($client)->postJson('/api/llamadas/'.$cancelled.'/cancelar')->assertOk();
        $this->assertDatabaseHas('llamadas', ['id_llamada' => $cancelled, 'estado' => 'cancelled']);

        $missed = $this->actingAs($client)->postJson('/api/casos/'.$caseId.'/llamadas')->assertCreated()->json('llamada.id_llamada');
        $this->travel(31)->seconds();
        $this->actingAs($lawyer)->getJson('/api/llamadas/entrantes')->assertOk()->assertJsonCount(0, 'entrantes');
        $this->assertDatabaseHas('llamadas', ['id_llamada' => $missed, 'estado' => 'missed']);
        $this->assertDatabaseHas('notificaciones', ['id_usuario' => $client->id_usuario, 'tipo' => 'llamada_perdida']);
        $this->assertDatabaseHas('notificaciones', ['id_usuario' => $lawyer->id_usuario, 'tipo' => 'llamada_perdida']);
    }

    public function test_existing_case_chat_remains_available_before_voice_migration_is_applied(): void
    {
        $lawyer = $this->usuario('abogado', 'voice-unmigrated-lawyer@example.test');
        DB::table('abogados')->insert(['id_usuario' => $lawyer->id_usuario, 'numero_matricula' => 'MAT-V3', 'ciudad' => 'Tarija', 'estado_aprobacion' => 'aprobado']);
        $lawyerId = (int) DB::table('abogados')->where('id_usuario', $lawyer->id_usuario)->value('id_abogado');
        $serviceId = DB::table('servicios')->insertGetId(['id_abogado' => $lawyerId, 'titulo' => 'Consulta', 'descripcion' => 'Asesoría']);
        $client = $this->usuario('cliente', 'voice-unmigrated-client@example.test');
        $clientId = DB::table('clientes')->insertGetId(['id_usuario' => $client->id_usuario]);
        $caseId = DB::table('solicitudes')->insertGetId(['id_cliente' => $clientId, 'id_servicio' => $serviceId, 'estado' => 'aceptada']);
        Schema::drop('senales_llamada');
        Schema::drop('llamadas');

        $this->actingAs($client)->getJson('/api/casos/'.$caseId.'/mensajes')->assertOk()->assertJsonCount(0, 'mensajes');
        $this->actingAs($client)->getJson('/api/casos/'.$caseId.'/llamadas')->assertOk()->assertJsonPath('disponible', false)->assertJsonCount(0, 'llamadas');
        $this->actingAs($client)->postJson('/api/casos/'.$caseId.'/llamadas')->assertStatus(503)->assertJsonPath('message', 'Las llamadas aún no están habilitadas en esta base de datos.');
    }

    public function test_disabled_user_sessions_are_blocked_from_authenticated_routes(): void
    {
        $disabled = $this->usuario('cliente', 'disabled@example.test');
        DB::table('usuarios')->where('id_usuario', $disabled->id_usuario)->update(['estado' => 'inactivo']);
        $disabled->estado = 'inactivo';
        $this->actingAs($disabled)->getJson('/api/solicitudes')->assertForbidden();
    }

    public function test_admin_decisions_use_existing_audit_enum_and_record_client_actions(): void
    {
        $admin = $this->usuario('administrador', 'admin-core@example.test');
        $lawyer = $this->usuario('abogado', 'approval@example.test');
        DB::table('abogados')->insert(['id_usuario' => $lawyer->id_usuario, 'numero_matricula' => 'MAT-5', 'ciudad' => 'Potosí', 'estado_aprobacion' => 'pendiente']);
        $lawyerId = (int) DB::table('abogados')->where('id_usuario', $lawyer->id_usuario)->value('id_abogado');
        $this->actingAs($admin)->patchJson('/api/admin/abogados/'.$lawyerId, ['estado_aprobacion' => 'aprobado'])->assertOk();
        $this->assertDatabaseHas('acciones_admin', ['id_administrador' => $admin->id_usuario, 'id_abogado' => $lawyerId, 'tipo_accion' => 'aprobar']);
        $this->assertDatabaseHas('notificaciones', ['id_usuario' => $lawyer->id_usuario, 'tipo' => 'estado_abogado']);

        $rejectedLawyer = $this->usuario('abogado', 'approval-rejected@example.test');
        DB::table('abogados')->insert(['id_usuario' => $rejectedLawyer->id_usuario, 'numero_matricula' => 'MAT-RJ', 'ciudad' => 'Potosí', 'estado_aprobacion' => 'pendiente']);
        $rejectedId = (int) DB::table('abogados')->where('id_usuario', $rejectedLawyer->id_usuario)->value('id_abogado');
        $this->actingAs($admin)->patchJson('/api/admin/abogados/'.$rejectedId, ['estado_aprobacion' => 'rechazado', 'motivo' => 'Documento profesional ilegible'])->assertOk();
        $this->assertDatabaseHas('acciones_admin', ['entidad_tipo' => 'abogado', 'entidad_id' => $rejectedId, 'estado_anterior' => 'pendiente', 'estado_nuevo' => 'rechazado', 'motivo' => 'Documento profesional ilegible']);

        $client = $this->usuario('cliente', 'deactivation@example.test');
        $this->actingAs($admin)->patchJson('/api/admin/usuarios/'.$client->id_usuario, ['estado' => 'inactivo'])->assertOk();
        $this->assertDatabaseHas('acciones_admin', ['id_administrador' => $admin->id_usuario, 'id_abogado' => null, 'tipo_accion' => 'deshabilitar']);
    }

    public function test_all_three_roles_can_log_in_and_receive_role_specific_destinations(): void
    {
        config(['session.driver' => 'database', 'session.table' => 'sessions']);
        $this->app['session']->forgetDrivers();
        $expected = [
            ['cliente', 'cliente-login@example.test', '/panel/cliente'],
            ['abogado', 'abogado-login@example.test', '/panel/abogado'],
            ['administrador', 'admin-login@example.test', '/administracion'],
        ];
        foreach ($expected as [$role, $email, $destination]) {
            $this->usuario($role, $email);
            if ($role === 'cliente') {
                for ($attempt = 0; $attempt < 6; $attempt++) {
                    $this->postJson('/acceso', ['correo' => $email, 'contrasena' => 'incorrecta'])
                        ->assertUnprocessable();
                }
            }
            $this->postJson('/acceso', ['correo' => $email, 'contrasena' => 'Password2026'])
                ->assertOk()->assertJsonPath('rol', $role)->assertJsonPath('redirect', $destination)
                ->assertJsonPath('message', 'Sesión iniciada correctamente.');

            $this->getJson('/api/sesion')->assertOk()
                ->assertJsonPath('autenticado', true)
                ->assertJsonPath('usuario.rol', $role);
            $this->get($destination)->assertOk();
            $this->assertGreaterThan(0, DB::table('sessions')->count());
        }
    }

    public function test_api_rate_limits_are_separate_per_endpoint_and_error_json_is_safe(): void
    {
        $client = $this->usuario('cliente', 'api-rate-limit@example.test');

        for ($attempt = 0; $attempt < 60; $attempt++) {
            $this->actingAs($client)->getJson('/api/notificaciones')->assertOk();
        }

        $limited = $this->actingAs($client)->getJson('/api/notificaciones')->assertTooManyRequests()
            ->assertJsonPath('message', 'La plataforma recibió varias solicitudes seguidas. Espera un momento e inténtalo nuevamente.')
            ->assertJsonMissingPath('trace')->assertJsonMissingPath('file');
        $this->assertSame('application/json', $limited->headers->get('content-type'));
        $this->actingAs($client)->getJson('/api/solicitudes')->assertOk();

        $this->actingAs($client)->getJson('/api/admin/dashboard')->assertForbidden()
            ->assertJsonPath('message', 'No tienes permiso para realizar esta acción.')
            ->assertJsonMissingPath('trace')->assertJsonMissingPath('file');
    }

    public function test_authenticated_client_and_lawyer_receive_calls_outside_the_panel(): void
    {
        $client = $this->usuario('cliente', 'global-call-client@example.test');
        $lawyer = $this->usuario('abogado', 'global-call-lawyer@example.test');

        $this->actingAs($client)->get('/')->assertOk()->assertSee('llamada-global-app', false);
        $this->actingAs($lawyer)->get('/abogados/9001')->assertOk()->assertSee('llamada-global-app', false);
        $this->actingAs($lawyer)->get('/panel/abogado')->assertOk()->assertSee('panel-app', false);
    }

    public function test_admin_dashboard_uses_database_counts_and_real_activity(): void
    {
        $admin = $this->usuario('administrador', 'admin-dashboard@example.test');
        $lawyer = $this->usuario('abogado', 'dashboard-lawyer@example.test');
        DB::table('abogados')->insert(['id_usuario' => $lawyer->id_usuario, 'numero_matricula' => 'MAT-D', 'ciudad' => 'La Paz', 'estado_aprobacion' => 'aprobado']);
        $lawyerId = (int) DB::table('abogados')->where('id_usuario', $lawyer->id_usuario)->value('id_abogado');
        $client = $this->usuario('cliente', 'dashboard-client@example.test');
        $clientId = DB::table('clientes')->insertGetId(['id_usuario' => $client->id_usuario]);
        $serviceId = DB::table('servicios')->insertGetId(['id_abogado' => $lawyerId, 'titulo' => 'Servicio real', 'descripcion' => 'Descripción']);
        $caseId = DB::table('solicitudes')->insertGetId(['id_cliente' => $clientId, 'id_servicio' => $serviceId, 'estado' => 'aceptada']);
        DB::table('pagos')->insert(['id_solicitud' => $caseId, 'id_cliente' => $clientId, 'monto' => '25.00', 'comprobante_path' => 'proof.pdf', 'estado' => 'confirmado']);
        DB::table('resenas')->insert(['id_solicitud' => $caseId, 'calificacion' => 4, 'comentario' => 'Reseña real']);

        $this->actingAs($admin)->getJson('/api/admin/dashboard')->assertOk()
            ->assertJsonPath('usuarios', 3)->assertJsonPath('clientes', 1)->assertJsonPath('abogados', 1)
            ->assertJsonPath('solicitudes', 1)->assertJsonPath('resenas', 1)->assertJsonPath('calificacion_promedio', 4)
            ->assertJsonPath('pagos_confirmados', '25.00')->assertJsonPath('solicitudes_por_estado.0.total', 1);
    }

    public function test_admin_routes_reject_clients_and_lawyers_even_when_url_is_known(): void
    {
        $client = $this->usuario('cliente', 'admin-denied-client@example.test');
        $lawyer = $this->usuario('abogado', 'admin-denied-lawyer@example.test');
        $paths = ['/api/admin/dashboard', '/api/admin/usuarios', '/api/admin/servicios', '/api/admin/solicitudes', '/api/admin/chats', '/api/admin/resenas', '/api/admin/pagos', '/api/admin/auditoria'];
        foreach ([$client, $lawyer] as $user) foreach ($paths as $path) $this->actingAs($user)->getJson($path)->assertForbidden();
    }

    public function test_admin_client_and_case_details_show_related_operational_data_without_chat_content(): void
    {
        $admin = $this->usuario('administrador', 'admin-detail@example.test');
        $client = $this->usuario('cliente', 'client-detail@example.test');
        $clientId = DB::table('clientes')->insertGetId(['id_usuario' => $client->id_usuario, 'telefono' => '70000000', 'direccion' => 'La Paz']);
        $lawyer = $this->usuario('abogado', 'detail-lawyer@example.test');
        DB::table('abogados')->insert(['id_usuario' => $lawyer->id_usuario, 'numero_matricula' => 'MAT-D2', 'ciudad' => 'Sucre', 'estado_aprobacion' => 'aprobado']);
        $lawyerId = (int) DB::table('abogados')->where('id_usuario', $lawyer->id_usuario)->value('id_abogado');
        $serviceId = DB::table('servicios')->insertGetId(['id_abogado' => $lawyerId, 'titulo' => 'Caso de prueba', 'descripcion' => 'Descripción']);
        $caseId = DB::table('solicitudes')->insertGetId(['id_cliente' => $clientId, 'id_servicio' => $serviceId, 'estado' => 'aceptada', 'monto_acordado' => '100.00']);
        DB::table('pagos')->insert(['id_solicitud' => $caseId, 'id_cliente' => $clientId, 'monto' => '30.00', 'comprobante_path' => 'private/proof.pdf', 'estado' => 'confirmado']);
        DB::table('mensajes')->insert(['id_solicitud' => $caseId, 'id_remitente' => $client->id_usuario, 'contenido' => 'Contenido jurídico privado']);

        $this->actingAs($admin)->getJson('/api/casos/'.$caseId.'/mensajes')->assertNotFound();
        $this->actingAs($admin)->getJson('/api/casos/'.$caseId.'/llamadas')->assertNotFound();
        $this->actingAs($admin)->getJson('/api/admin/clientes/'.$client->id_usuario)->assertOk()->assertJsonPath('cliente.solicitudes.0.id_solicitud', $caseId)->assertJsonPath('cliente.pagos.0.monto', '30.00')->assertJsonMissing(['contenido' => 'Contenido jurídico privado']);
        $this->actingAs($admin)->getJson('/api/admin/solicitudes/'.$caseId)->assertOk()->assertJsonPath('pagado', '30.00')->assertJsonPath('saldo', '70.00')->assertJsonMissing(['contenido' => 'Contenido jurídico privado']);
        $this->actingAs($admin)->getJson('/api/admin/chats')->assertOk()->assertJsonPath('chats.total', 1)->assertJsonPath('chats.data.0.id_solicitud', $caseId)->assertJsonMissing(['contenido' => 'Contenido jurídico privado']);
        $this->actingAs($admin)->getJson('/api/admin/solicitudes/'.$caseId.'/conversacion?motivo=Revisión administrativa')->assertOk()->assertJsonPath('mensajes.0.contenido', 'Contenido jurídico privado');
    }

    public function test_admin_filters_and_paginates_users_and_services(): void
    {
        $admin = $this->usuario('administrador', 'admin-filter@example.test');
        $first = $this->usuario('cliente', 'filter-first@example.test');
        $second = $this->usuario('cliente', 'filter-second@example.test');
        $this->actingAs($admin)->getJson('/api/admin/usuarios?rol=cliente&q=second&per_page=1')->assertOk()->assertJsonPath('usuarios.total', 1)->assertJsonPath('usuarios.data.0.id_usuario', $second->id_usuario);
        $lawyer = $this->usuario('abogado', 'filter-lawyer@example.test');
        DB::table('abogados')->insert(['id_usuario' => $lawyer->id_usuario, 'numero_matricula' => 'MAT-F', 'ciudad' => 'Tarija', 'estado_aprobacion' => 'aprobado']);
        $lawyerId = (int) DB::table('abogados')->where('id_usuario', $lawyer->id_usuario)->value('id_abogado');
        DB::table('servicios')->insert(['id_abogado' => $lawyerId, 'titulo' => 'Visible', 'descripcion' => 'Texto']);
        DB::table('servicios')->insert(['id_abogado' => $lawyerId, 'titulo' => 'Oculto', 'descripcion' => 'Texto', 'estado' => 'inactivo']);
        $this->actingAs($admin)->getJson('/api/admin/servicios?estado=inactivo')->assertOk()->assertJsonPath('servicios.total', 1)->assertJsonPath('servicios.data.0.titulo', 'Oculto');
    }

    public function test_admin_review_moderation_requires_reason_records_states_and_filters_results(): void
    {
        $admin = $this->usuario('administrador', 'admin-review@example.test');
        $lawyer = $this->usuario('abogado', 'review-lawyer@example.test');
        DB::table('abogados')->insert(['id_usuario' => $lawyer->id_usuario, 'numero_matricula' => 'MAT-R', 'ciudad' => 'La Paz', 'estado_aprobacion' => 'aprobado']);
        $lawyerId = (int) DB::table('abogados')->where('id_usuario', $lawyer->id_usuario)->value('id_abogado');
        $client = $this->usuario('cliente', 'review-client@example.test');
        $clientId = DB::table('clientes')->insertGetId(['id_usuario' => $client->id_usuario]);
        $serviceId = DB::table('servicios')->insertGetId(['id_abogado' => $lawyerId, 'titulo' => 'Reseña', 'descripcion' => 'Texto']);
        $caseId = DB::table('solicitudes')->insertGetId(['id_cliente' => $clientId, 'id_servicio' => $serviceId, 'estado' => 'finalizada']);
        $reviewId = DB::table('resenas')->insertGetId(['id_solicitud' => $caseId, 'calificacion' => 2, 'comentario' => 'Comentario moderable']);
        $this->actingAs($client)->getJson('/api/solicitudes')->assertOk()->assertJsonPath('solicitudes.0.id_resena', $reviewId);

        $this->actingAs($admin)->patchJson('/api/admin/resenas/'.$reviewId, ['estado_moderacion' => 'oculta'])->assertUnprocessable()->assertJsonValidationErrors('motivo');
        $this->actingAs($admin)->patchJson('/api/admin/resenas/'.$reviewId, ['estado_moderacion' => 'oculta', 'motivo' => 'Contenido inapropiado'])->assertOk();
        $this->assertDatabaseHas('acciones_admin', ['entidad_tipo' => 'reseña', 'entidad_id' => $reviewId, 'estado_anterior' => 'visible', 'estado_nuevo' => 'oculta', 'motivo' => 'Contenido inapropiado']);
        $this->actingAs($admin)->getJson('/api/admin/resenas?estado=oculta&calificacion=2')->assertOk()->assertJsonPath('resenas.total', 1)->assertJsonPath('resenas.data.0.estado_moderacion', 'oculta');
        $this->getJson('/api/abogados/'.$lawyerId)->assertOk()->assertJsonCount(0, 'abogado.resenas');
    }

    public function test_admin_audit_is_searchable_and_state_changes_store_only_safe_metadata(): void
    {
        $admin = $this->usuario('administrador', 'admin-audit@example.test');
        $client = $this->usuario('cliente', 'audit-client@example.test');
        $this->actingAs($admin)->patchJson('/api/admin/usuarios/'.$client->id_usuario, ['estado' => 'inactivo', 'motivo' => 'Cuenta solicitada para revisión'])->assertOk();
        $this->assertDatabaseHas('acciones_admin', ['id_administrador' => $admin->id_usuario, 'entidad_tipo' => 'cliente', 'entidad_id' => $client->id_usuario, 'estado_anterior' => 'activo', 'estado_nuevo' => 'inactivo', 'motivo' => 'Cuenta solicitada para revisión']);
        $this->actingAs($admin)->getJson('/api/admin/auditoria?q=solicitada')->assertOk()->assertJsonPath('acciones.total', 1)->assertJsonPath('acciones.data.0.administrador_nombre', 'Usuario');
        $this->actingAs($admin)->getJson('/api/admin/auditoria?tipo_accion=deshabilitar')->assertJsonPath('acciones.total', 1);
    }

    public function test_admin_can_view_authorized_payment_receipts_without_receipt_paths_in_lists(): void
    {
        Storage::fake('private');
        Storage::disk('private')->put('private/admin-proof.pdf', '%PDF-1.4');
        $admin = $this->usuario('administrador', 'admin-payments@example.test');
        $lawyer = $this->usuario('abogado', 'admin-pay-lawyer@example.test');
        DB::table('abogados')->insert(['id_usuario' => $lawyer->id_usuario, 'numero_matricula' => 'MAT-P', 'ciudad' => 'Oruro', 'estado_aprobacion' => 'aprobado']);
        $lawyerId = (int) DB::table('abogados')->where('id_usuario', $lawyer->id_usuario)->value('id_abogado');
        $client = $this->usuario('cliente', 'admin-pay-client@example.test');
        $clientId = DB::table('clientes')->insertGetId(['id_usuario' => $client->id_usuario]);
        $serviceId = DB::table('servicios')->insertGetId(['id_abogado' => $lawyerId, 'titulo' => 'Pago', 'descripcion' => 'Texto']);
        $caseId = DB::table('solicitudes')->insertGetId(['id_cliente' => $clientId, 'id_servicio' => $serviceId, 'estado' => 'aceptada']);
        $paymentId = DB::table('pagos')->insertGetId(['id_solicitud' => $caseId, 'id_cliente' => $clientId, 'monto' => '20.00', 'comprobante_path' => 'private/admin-proof.pdf', 'estado' => 'pendiente']);
        $this->actingAs($admin)->getJson('/api/admin/pagos?estado=pendiente')->assertOk()->assertJsonPath('pagos.total', 1)->assertJsonPath('resumen.total', 1)->assertJsonPath('resumen.pendientes', 1)->assertJsonMissing(['comprobante_path' => 'private/admin-proof.pdf']);
        $this->actingAs($admin)->get('/api/admin/pagos/'.$paymentId.'/comprobante')->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->actingAs($client)->get('/api/admin/pagos/'.$paymentId.'/comprobante')->assertForbidden();
    }

    public function test_admin_request_state_management_obeys_transitions_and_payment_rules(): void
    {
        $admin = $this->usuario('administrador', 'admin-case-state@example.test');
        $lawyer = $this->usuario('abogado', 'admin-case-lawyer@example.test');
        DB::table('abogados')->insert(['id_usuario' => $lawyer->id_usuario, 'numero_matricula' => 'MAT-AS', 'ciudad' => 'La Paz', 'estado_aprobacion' => 'aprobado']);
        $lawyerId = (int) DB::table('abogados')->where('id_usuario', $lawyer->id_usuario)->value('id_abogado');
        $serviceId = DB::table('servicios')->insertGetId(['id_abogado' => $lawyerId, 'titulo' => 'Estado', 'descripcion' => 'Texto']);
        $client = $this->usuario('cliente', 'admin-case-client@example.test');
        $clientId = DB::table('clientes')->insertGetId(['id_usuario' => $client->id_usuario]);
        $caseId = DB::table('solicitudes')->insertGetId(['id_cliente' => $clientId, 'id_servicio' => $serviceId, 'estado' => 'pendiente', 'monto_acordado' => '50.00']);

        $this->actingAs($admin)->patchJson('/api/admin/solicitudes/'.$caseId, ['estado' => 'finalizada', 'motivo' => 'No permitido'])->assertUnprocessable();
        $this->actingAs($admin)->patchJson('/api/admin/solicitudes/'.$caseId, ['estado' => 'aceptada', 'motivo' => 'Gestión administrativa'])->assertOk();
        $this->actingAs($admin)->patchJson('/api/admin/solicitudes/'.$caseId, ['estado' => 'finalizada', 'motivo' => 'Cierre de caso'])->assertUnprocessable();
        DB::table('pagos')->insert(['id_solicitud' => $caseId, 'id_cliente' => $clientId, 'monto' => '50.00', 'comprobante_path' => 'proof.pdf', 'estado' => 'confirmado']);
        $this->actingAs($admin)->patchJson('/api/admin/solicitudes/'.$caseId, ['estado' => 'finalizada', 'motivo' => 'Cierre solicitado'])->assertOk();
        $this->assertDatabaseHas('solicitudes', ['id_solicitud' => $caseId, 'estado' => 'finalizada']);
        $this->assertDatabaseHas('acciones_admin', ['entidad_tipo' => 'solicitud', 'entidad_id' => $caseId, 'estado_anterior' => 'aceptada', 'estado_nuevo' => 'finalizada', 'motivo' => 'Cierre solicitado']);
        $this->actingAs($admin)->patchJson('/api/admin/solicitudes/'.$caseId, ['estado' => 'aceptada', 'motivo' => 'Intento inválido'])->assertUnprocessable();
    }

    private function usuario(string $rol, string $correo): Usuario
    {
        $id = DB::table('usuarios')->insertGetId([
            'nombre' => 'Usuario', 'apellido' => ucfirst($rol), 'correo' => $correo,
            'contrasena' => Hash::make('Password2026'), 'rol' => $rol, 'estado' => 'activo',
        ]);
        return Usuario::find($id);
    }

    private function png(string $name): UploadedFile
    {
        $bytes = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR4nGNgYAAAAAMAASsJTYQAAAAASUVORK5CYII=');
        $directory = storage_path('framework/testing');
        if (! is_dir($directory)) mkdir($directory, 0775, true);
        $path = tempnam($directory, 'lc-');
        file_put_contents($path, $bytes);
        $this->temporaryUploads[] = $path;
        return new UploadedFile($path, $name, 'image/png', UPLOAD_ERR_OK, true);
    }

    private function pdf(string $name): UploadedFile
    {
        $bytes = "%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\n%%EOF";
        $directory = storage_path('framework/testing');
        if (! is_dir($directory)) mkdir($directory, 0775, true);
        $path = tempnam($directory, 'lc-');
        file_put_contents($path, $bytes);
        $this->temporaryUploads[] = $path;
        return new UploadedFile($path, $name, 'application/pdf', UPLOAD_ERR_OK, true);
    }

    private function docx(string $name): UploadedFile
    {
        $directory = storage_path('framework/testing');
        if (! is_dir($directory)) mkdir($directory, 0775, true);
        $path = tempnam($directory, 'lc-');
        $zip = new \ZipArchive();
        $zip->open($path, \ZipArchive::CREATE | \ZipArchive::OVERWRITE);
        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="xml" ContentType="application/xml"/></Types>');
        $zip->addFromString('word/document.xml', '<?xml version="1.0"?><w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body/></w:document>');
        $zip->close();
        $this->temporaryUploads[] = $path;
        return new UploadedFile($path, $name, 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', UPLOAD_ERR_OK, true);
    }
}
