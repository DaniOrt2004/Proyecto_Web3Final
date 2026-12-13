<?php

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

require dirname(__DIR__).'/vendor/autoload.php';
$app = require dirname(__DIR__).'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$connection = DB::connection();
$config = $connection->getConfig();
$server = DB::selectOne('SELECT DATABASE() AS db, @@port AS port');
if (($config['host'] ?? null) !== '127.0.0.1' || (int) ($config['port'] ?? 0) !== 3310
    || $server->db !== 'legalconecta_stage51_repro_20261211' || (int) $server->port !== 3310) {
    fwrite(STDERR, "Refusing to seed: connection is not the isolated local stage 5.1 database.\n");
    exit(2);
}

$password = Hash::make('LegalConectaStage512!');
$fixtures = [
    ['demo-v1-stage512-ana@legalconecta.test', 'Ana', 'Vargas', 'La Paz', 'Abogada con experiencia en derecho civil y contratos.', 8, 'MAT-DEMO-512-A', 'Derecho civil'],
    ['demo-v1-stage512-diego@legalconecta.test', 'Diego', 'Rojas', 'Cochabamba', 'Profesional con experiencia en asesoría empresarial.', 11, 'MAT-DEMO-512-B', 'Derecho empresarial'],
];

$createdLawyers = [];
DB::transaction(function () use ($fixtures, $password, &$createdLawyers): void {
    $specialtyIds = [];
    foreach (['Derecho civil', 'Derecho empresarial'] as $name) {
        $specialtyIds[$name] = DB::table('especialidades')->where('nombre', $name)->value('id_especialidad');
        if (! $specialtyIds[$name]) $specialtyIds[$name] = DB::table('especialidades')->insertGetId(['nombre' => $name, 'estado' => 'activo']);
    }

    foreach ($fixtures as [$email, $first, $last, $city, $description, $experience, $license, $specialty]) {
        $user = DB::table('usuarios')->where('correo', $email)->first();
        if (! $user) {
            $userId = DB::table('usuarios')->insertGetId(['nombre' => $first, 'apellido' => $last, 'correo' => $email, 'contrasena' => $password, 'rol' => 'abogado', 'estado' => 'activo']);
            $lawyerId = DB::table('abogados')->insertGetId(['id_usuario' => $userId, 'numero_matricula' => $license, 'descripcion' => $description, 'experiencia_anios' => $experience, 'ciudad' => $city, 'estado_aprobacion' => 'aprobado']);
            DB::table('abogado_especialidad')->insertOrIgnore(['id_abogado' => $lawyerId, 'id_especialidad' => $specialtyIds[$specialty]]);
            DB::table('servicios')->insert(['id_abogado' => $lawyerId, 'titulo' => "Consulta {$specialty}", 'descripcion' => 'Orientación inicial y revisión de antecedentes.', 'precio_referencial' => '180.00', 'estado' => 'activo']);
            $user = (object) ['id_usuario' => $userId];
        } else {
            $lawyerId = DB::table('abogados')->where('id_usuario', $user->id_usuario)->value('id_abogado');
        }
        if (! $lawyerId) continue;
        if (! DB::table('disponibilidad_abogado')->where('id_abogado', $lawyerId)->exists()) {
            foreach ([1, 2, 3, 4, 5] as $weekday) DB::table('disponibilidad_abogado')->insert([
                'id_abogado' => $lawyerId, 'dia_semana' => $weekday, 'hora_inicio' => '09:00:00', 'hora_fin' => '12:00:00', 'activo' => true,
            ]);
        }
        $createdLawyers[] = (int) $lawyerId;
    }

    $clientEmail = 'cliente.stage512@example.test';
    $client = DB::table('usuarios')->where('correo', $clientEmail)->first();
    if (! $client) {
        $clientUserId = DB::table('usuarios')->insertGetId(['nombre' => 'Camila', 'apellido' => 'Prueba', 'correo' => $clientEmail, 'contrasena' => $password, 'rol' => 'cliente', 'estado' => 'activo']);
        $clientId = DB::table('clientes')->insertGetId(['id_usuario' => $clientUserId, 'telefono' => '70000112']);
        $client = (object) ['id_usuario' => $clientUserId];
    } else {
        $clientId = DB::table('clientes')->where('id_usuario', $client->id_usuario)->value('id_cliente');
    }

    $time = CarbonImmutable::now('America/La_Paz')->addDays(8)->startOfDay();
    while ($time->isWeekend()) $time = $time->addDay();
    foreach (array_slice($createdLawyers, 0, 2) as $index => $lawyerId) {
        if (DB::table('citas')->where('id_cliente', $clientId)->where('id_abogado', $lawyerId)->where('motivo', 'Cita ficticia stage 5.1.2')->exists()) continue;
        $start = $time->setTime(9 + $index, 0);
        DB::table('citas')->insert([
            'id_cliente' => $clientId, 'id_abogado' => $lawyerId,
            'fecha_hora_inicio' => $start->format('Y-m-d H:i:s'), 'fecha_hora_fin' => $start->addHour()->format('Y-m-d H:i:s'),
            'motivo' => 'Cita ficticia stage 5.1.2', 'estado' => $index === 0 ? 'confirmada' : 'pendiente',
        ]);
    }
});

echo json_encode(['database' => $server->db, 'added_lawyer_ids' => $createdLawyers, 'client_email' => 'cliente.stage512@example.test', 'appointment_count' => DB::table('citas')->where('motivo', 'Cita ficticia stage 5.1.2')->count()], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT).PHP_EOL;
