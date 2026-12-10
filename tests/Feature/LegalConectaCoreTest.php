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
        Schema::create('clientes', function (Blueprint $table) {
            $table->increments('id_cliente'); $table->unsignedInteger('id_usuario')->unique(); $table->string('telefono', 20)->nullable(); $table->string('direccion', 200)->nullable(); $table->timestamp('fecha_creacion')->useCurrent();
        });
        Schema::create('abogados', function (Blueprint $table) {
            $table->increments('id_abogado'); $table->unsignedInteger('id_usuario')->unique(); $table->string('numero_matricula', 100); $table->text('descripcion')->nullable();
            $table->integer('experiencia_anios')->default(0); $table->string('telefono_profesional', 20)->nullable(); $table->string('ciudad', 100)->nullable();
            $table->string('estado_aprobacion')->default('pendiente'); $table->dateTime('fecha_aprobacion')->nullable(); $table->string('qr_pago_path', 500)->nullable(); $table->timestamp('fecha_registro')->useCurrent();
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
        });
        Schema::create('mensajes', function (Blueprint $table) {
            $table->increments('id_mensaje'); $table->integer('id_solicitud'); $table->integer('id_remitente'); $table->text('contenido')->nullable(); $table->string('archivo_path', 500)->nullable(); $table->string('tipo', 20)->default('texto'); $table->timestamp('leido_at')->nullable(); $table->timestamp('fecha_envio')->useCurrent();
        });
        Schema::create('pagos', function (Blueprint $table) {
            $table->increments('id_pago'); $table->integer('id_solicitud'); $table->integer('id_cliente'); $table->decimal('monto', 10, 2); $table->string('comprobante_path', 500); $table->string('referencia', 255)->nullable(); $table->string('estado', 20)->default('pendiente'); $table->integer('id_revisor')->nullable(); $table->timestamp('fecha_revision')->nullable(); $table->timestamp('fecha_pago')->useCurrent();
        });
        Schema::create('notificaciones', function (Blueprint $table) {
            $table->increments('id_notificacion'); $table->integer('id_usuario'); $table->string('tipo', 60); $table->string('mensaje', 500); $table->json('datos')->nullable(); $table->timestamp('leido_at')->nullable(); $table->timestamp('fecha_creacion')->useCurrent();
        });
    }

    protected function tearDown(): void
    {
        foreach ($this->temporaryUploads as $path) if (is_file($path)) unlink($path);
        parent::tearDown();
    }

    public function test_public_registration_creates_client_and_pending_lawyer_without_allowing_admin_role(): void
    {
        $this->postJson('/registro.php', [
            'nombre' => 'Ana', 'apellido' => 'Cliente', 'correo' => 'ana@example.test', 'telefono' => '70000000',
            'rol' => 'cliente', 'contrasena' => 'Password2026', 'contrasena_confirmation' => 'Password2026',
        ])->assertCreated();
        $this->assertDatabaseHas('clientes', ['id_usuario' => 1, 'telefono' => '70000000']);
        $this->assertTrue(Hash::check('Password2026', Usuario::find(1)->contrasena));

        $this->postJson('/registro.php', [
            'nombre' => 'Luis', 'apellido' => 'Abogado', 'correo' => 'luis@example.test', 'rol' => 'abogado',
            'matricula' => 'MAT-1', 'ciudad' => 'La Paz', 'contrasena' => 'Password2026', 'contrasena_confirmation' => 'Password2026',
        ])->assertCreated();
        $this->assertDatabaseHas('abogados', ['id_usuario' => 2, 'estado_aprobacion' => 'pendiente']);

        $this->postJson('/registro.php', [
            'nombre' => 'Admin', 'apellido' => 'No', 'correo' => 'admin@example.test', 'rol' => 'administrador',
            'contrasena' => 'Password2026', 'contrasena_confirmation' => 'Password2026',
        ])->assertUnprocessable();
        $this->postJson('/registro.php', [
            'nombre' => 'Bea', 'apellido' => 'Prueba', 'correo' => 'bea@example.test', 'rol' => 'cliente',
            'contrasena' => 'short', 'contrasena_confirmation' => 'different',
        ])->assertUnprocessable()->assertJsonValidationErrors(['contrasena']);
    }

    public function test_spanish_validation_and_utf8_http_responses(): void
    {
        config(['app.locale' => 'es', 'app.fallback_locale' => 'es']);
        $page = $this->get('/')->assertOk();
        $this->assertStringContainsString('charset=utf-8', strtolower((string) $page->headers->get('Content-Type')));
        $this->assertStringContainsString('Proyecto académico de demostración', $page->getContent());

        $validation = $this->postJson('/registro.php', [])->assertUnprocessable();
        $this->assertStringContainsString('application/json', (string) $validation->headers->get('Content-Type'));
        $validation->assertJsonPath('errors.nombre.0', 'El campo nombre es obligatorio.');

        $this->getJson('/api-solicitudes.php')->assertUnauthorized()
            ->assertJsonPath('message', 'Tu sesión expiró. Inicia sesión nuevamente.');
    }

    public function test_service_request_completion_and_review_enforce_roles_and_ownership(): void
    {
        $lawyer = $this->usuario('abogado', 'lawyer@example.test');
        DB::table('abogados')->insert(['id_usuario' => $lawyer->id_usuario, 'numero_matricula' => 'MAT-2', 'ciudad' => 'Sucre', 'estado_aprobacion' => 'aprobado']);
        $lawyerId = (int) DB::table('abogados')->where('id_usuario', $lawyer->id_usuario)->value('id_abogado');
        $this->actingAs($lawyer)->postJson('/api-servicios.php', ['titulo' => 'Consulta', 'descripcion' => 'Asesoría inicial', 'precio_referencial' => '180.00'])->assertOk();
        $serviceId = (int) DB::table('servicios')->value('id_servicio');

        $client = $this->usuario('cliente', 'client@example.test');
        DB::table('clientes')->insert(['id_usuario' => $client->id_usuario, 'telefono' => '70000001']);
        $this->actingAs($client)->postJson('/api-solicitudes.php', ['id_servicio' => $serviceId, 'mensaje' => 'Necesito orientación'])->assertCreated();
        $requestId = (int) DB::table('solicitudes')->value('id_solicitud');
        $this->actingAs($client)->postJson('/api-solicitudes.php', ['id_servicio' => $serviceId, 'mensaje' => 'Solicitud repetida'])->assertUnprocessable();

        $this->actingAs($client)->postJson('/api-resenas.php', ['id_solicitud' => $requestId, 'calificacion' => 5])->assertForbidden();
        $this->actingAs($lawyer)->patchJson('/api-solicitudes.php/'.$requestId, ['estado' => 'aceptada'])->assertOk();
        $this->actingAs($lawyer)->patchJson('/api-solicitudes.php/'.$requestId, ['estado' => 'finalizada'])->assertOk();
        $this->actingAs($client)->postJson('/api-resenas.php', ['id_solicitud' => $requestId, 'calificacion' => 5, 'comentario' => 'Atención clara'])->assertCreated();
        $this->actingAs($client)->postJson('/api-resenas.php', ['id_solicitud' => $requestId, 'calificacion' => 4])->assertUnprocessable();
        $this->assertDatabaseHas('resenas', ['id_solicitud' => $requestId, 'calificacion' => 5]);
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

        $this->actingAs($client)->post('/api-casos/'.$caseId.'/pagos', ['monto' => '80.00', 'comprobante' => $this->png('proof.png')])->assertCreated();
        $this->actingAs($lawyer)->getJson('/api-casos/'.$caseId.'/pagos')->assertOk()->assertJsonPath('saldo', '180.00');
        $payment = (int) DB::table('pagos')->value('id_pago');
        $this->actingAs($lawyer)->patchJson('/api-casos/'.$caseId.'/pagos/'.$payment, ['estado' => 'confirmado'])->assertOk();
        $this->actingAs($lawyer)->getJson('/api-casos/'.$caseId.'/pagos')->assertJsonPath('pagado', '80.00')->assertJsonPath('saldo', '100.00');

        $this->actingAs($client)->post('/api-casos/'.$caseId.'/pagos', ['monto' => '50.00', 'comprobante' => $this->png('proof2.png')])->assertCreated();
        $second = (int) DB::table('pagos')->orderByDesc('id_pago')->value('id_pago');
        $this->actingAs($lawyer)->patchJson('/api-casos/'.$caseId.'/pagos/'.$second, ['estado' => 'confirmado'])->assertOk();
        $this->actingAs($client)->post('/api-casos/'.$caseId.'/pagos', ['monto' => '50.00', 'comprobante' => $this->png('proof3.png')])->assertCreated();
        $third = (int) DB::table('pagos')->orderByDesc('id_pago')->value('id_pago');
        $this->actingAs($lawyer)->patchJson('/api-casos/'.$caseId.'/pagos/'.$third, ['estado' => 'confirmado'])->assertOk();
        $this->actingAs($client)->getJson('/api-casos/'.$caseId.'/pagos')->assertJsonPath('pagado', '180.00')->assertJsonPath('saldo', '0.00');
        $this->assertDatabaseHas('notificaciones', ['id_usuario' => $client->id_usuario, 'tipo' => 'pago_revisado']);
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

        $this->actingAs($client)->post('/api-casos/'.$caseId.'/mensajes', ['contenido' => 'Adjunto el documento', 'imagen' => $this->png('evidence.png')])->assertCreated();
        $message = (int) DB::table('mensajes')->value('id_mensaje');
        $this->actingAs($lawyer)->get('/api-casos/'.$caseId.'/mensajes/'.$message.'/archivo')->assertOk();
        $outsider = $this->usuario('cliente', 'outsider@example.test');
        DB::table('clientes')->insert(['id_usuario' => $outsider->id_usuario]);
        $this->actingAs($outsider)->get('/api-casos/'.$caseId.'/mensajes')->assertNotFound();
    }

    public function test_disabled_user_sessions_are_blocked_from_authenticated_routes(): void
    {
        $disabled = $this->usuario('cliente', 'disabled@example.test');
        DB::table('usuarios')->where('id_usuario', $disabled->id_usuario)->update(['estado' => 'inactivo']);
        $disabled->estado = 'inactivo';
        $this->actingAs($disabled)->getJson('/api-solicitudes.php')->assertForbidden();
    }

    public function test_admin_decisions_use_existing_audit_enum_and_record_client_actions(): void
    {
        $admin = $this->usuario('administrador', 'admin-core@example.test');
        $lawyer = $this->usuario('abogado', 'approval@example.test');
        DB::table('abogados')->insert(['id_usuario' => $lawyer->id_usuario, 'numero_matricula' => 'MAT-5', 'ciudad' => 'Potosí', 'estado_aprobacion' => 'pendiente']);
        $lawyerId = (int) DB::table('abogados')->where('id_usuario', $lawyer->id_usuario)->value('id_abogado');
        $this->actingAs($admin)->patchJson('/admin/api/abogados/'.$lawyerId, ['estado_aprobacion' => 'aprobado'])->assertOk();
        $this->assertDatabaseHas('acciones_admin', ['id_administrador' => $admin->id_usuario, 'id_abogado' => $lawyerId, 'tipo_accion' => 'aprobar']);
        $this->assertDatabaseHas('notificaciones', ['id_usuario' => $lawyer->id_usuario, 'tipo' => 'estado_abogado']);

        $client = $this->usuario('cliente', 'deactivation@example.test');
        $this->actingAs($admin)->patchJson('/admin/api/usuarios/'.$client->id_usuario, ['estado' => 'inactivo'])->assertOk();
        $this->assertDatabaseHas('acciones_admin', ['id_administrador' => $admin->id_usuario, 'id_abogado' => null, 'tipo_accion' => 'deshabilitar']);
    }

    public function test_all_three_roles_can_log_in_and_receive_role_specific_destinations(): void
    {
        $expected = [
            ['cliente', 'cliente-login@example.test', '/panel-cliente.php'],
            ['abogado', 'abogado-login@example.test', '/panel-abogado.php'],
            ['administrador', 'admin-login@example.test', '/admin/dashboard.php'],
        ];
        foreach ($expected as [$role, $email, $destination]) {
            $this->usuario($role, $email);
            $this->postJson('/login.php', ['correo' => $email, 'contrasena' => 'Password2026'])
                ->assertOk()->assertJsonPath('rol', $role)->assertJsonPath('redirect', $destination)
                ->assertJsonPath('message', 'Sesión iniciada correctamente.');
        }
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
}
