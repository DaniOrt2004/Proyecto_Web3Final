<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/shared/auth.php';

$usuario = exigir_usuario('abogado');
$pdo = db();

$stmt = $pdo->prepare(
    'SELECT id_abogado, estado_aprobacion
     FROM abogados
     WHERE id_usuario = ?
     LIMIT 1'
);
$stmt->execute([$usuario['id_usuario']]);
$abogado = $stmt->fetch();

if (!$abogado) {
    http_response_code(403);
    exit('Perfil de abogado no encontrado.');
}

$error = '';
$mensaje = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $idSolicitud = filter_input(
        INPUT_POST,
        'id_solicitud',
        FILTER_VALIDATE_INT
    );

    $accion = (string)($_POST['accion'] ?? '');

    if ($abogado['estado_aprobacion'] !== 'aprobado') {
        $error = 'Tu perfil debe estar aprobado para gestionar solicitudes.';
    } elseif (!$idSolicitud || !in_array($accion, ['aceptar', 'rechazar', 'finalizar'], true)) {
        $error = 'Solicitud o acción no válida.';
    } else {
        $nuevoEstado = match ($accion) {
            'aceptar' => 'aceptada',
            'rechazar' => 'rechazada',
            'finalizar' => 'finalizada'
        };

        $estadoAnterior = $accion === 'finalizar'
            ? 'aceptada'
            : 'pendiente';

        try {
            $stmt = $pdo->prepare(
                "UPDATE solicitudes sol
                 INNER JOIN servicios s
                    ON s.id_servicio = sol.id_servicio
                 INNER JOIN abogados a
                    ON a.id_abogado = s.id_abogado
                 SET sol.estado = ?
                 WHERE sol.id_solicitud = ?
                   AND a.id_usuario = ?
                   AND a.estado_aprobacion = 'aprobado'
                   AND sol.estado = ?"
            );

            $stmt->execute([
                $nuevoEstado,
                $idSolicitud,
                $usuario['id_usuario'],
                $estadoAnterior
            ]);

            if ($stmt->rowCount() === 1) {
                header(
                    'Location: /solicitudes-abogado.php?actualizado=1',
                    true,
                    303
                );
                exit;
            }

            $error = 'La solicitud ya fue respondida o no está disponible.';
        } catch (Throwable $e) {
            error_log($e->getMessage());
            $error = 'No fue posible actualizar la solicitud.';
        }
    }
}

if (($_GET['actualizado'] ?? '') === '1') {
    $mensaje = 'La solicitud se actualizó correctamente.';
}

$stmt = $pdo->prepare(
    'SELECT sol.id_solicitud, sol.mensaje,
            sol.estado, sol.fecha_solicitud,
            s.titulo AS servicio,
            u.nombre, u.apellido, u.correo
     FROM solicitudes sol
     INNER JOIN servicios s ON s.id_servicio = sol.id_servicio
     INNER JOIN abogados a ON a.id_abogado = s.id_abogado
     INNER JOIN clientes c ON c.id_cliente = sol.id_cliente
     INNER JOIN usuarios u ON u.id_usuario = c.id_usuario
     WHERE a.id_usuario = ?
     ORDER BY sol.fecha_solicitud DESC, sol.id_solicitud DESC'
);

$stmt->execute([$usuario['id_usuario']]);
$solicitudes = $stmt->fetchAll();

$pendientes = 0;
foreach ($solicitudes as $solicitud) {
    if ($solicitud['estado'] === 'pendiente') {
        $pendientes++;
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Solicitudes recibidas | LegalConecta</title>
<style>
*{box-sizing:border-box}
body{margin:0;background:#f4f6f9;color:#172b4d;font-family:Arial,sans-serif}
header{background:#172b4d;color:#fff;padding:22px 7%}
header a{color:#fff;text-decoration:none;font-size:23px;font-weight:bold}
main{max-width:1050px;margin:40px auto;padding:0 20px}
h1{font-size:30px}
a{color:#172b4d}
.muted{color:#64748b}
.card{background:#fff;border:1px solid #e2e8f0;border-radius:12px;padding:25px;margin:18px 0}
.card h2{margin-top:0;font-size:21px}
.estado{display:inline-block;background:#fef3c7;color:#92400e;padding:7px 13px;border-radius:20px;font-weight:bold}
.aceptada{background:#dcfce7;color:#166534}
.rechazada{background:#fee2e2;color:#991b1b}
.finalizada{background:#dbeafe;color:#1e40af}
.acciones{display:flex;gap:12px;flex-wrap:wrap;margin-top:20px}
button{border:0;border-radius:8px;padding:12px 20px;font-weight:bold;cursor:pointer;background:#d5b77b;color:#172b4d}
button.rechazar{background:#fee2e2;color:#991b1b}
.alert{padding:14px;border-radius:8px;margin:18px 0}
.success{background:#dcfce7;color:#166534}
.error{background:#fee2e2;color:#991b1b}
.mensaje{white-space:pre-wrap;line-height:1.6;background:#f8fafc;padding:16px;border-radius:8px}
</style>
<link rel="stylesheet" href="/assets/interfaz.css">
</head>
<body>
<?php render_menu_publico(usuario_actual()); ?>
<main>
<p><a href="/panel-abogado.php">Volver a mi panel</a></p>
<h1>Solicitudes recibidas</h1>
<p class="muted">
Tienes <?= $pendientes ?> solicitud(es) pendiente(s) de respuesta.
</p>

<?php if ($mensaje): ?>
<div class="alert success"><?= esc($mensaje) ?></div>
<?php endif; ?>

<?php if ($error): ?>
<div class="alert error"><?= esc($error) ?></div>
<?php endif; ?>

<?php if (!$solicitudes): ?>
<section class="card">
<p>Todavía no has recibido solicitudes de clientes.</p>
</section>
<?php endif; ?>

<?php foreach ($solicitudes as $solicitud): ?>
<section class="card">
<h2><?= esc($solicitud['servicio']) ?></h2>

<p>
<strong>Cliente:</strong>
<?= esc($solicitud['nombre'] . ' ' . $solicitud['apellido']) ?>
</p>

<p><strong>Correo:</strong> <?= esc($solicitud['correo']) ?></p>

<p><strong>Fecha:</strong> <?= esc($solicitud['fecha_solicitud']) ?></p>

<p><strong>Estado:</strong>
<span class="estado <?= esc($solicitud['estado']) ?>">
<?= esc(ucfirst($solicitud['estado'])) ?>
</span>
</p>

<h3>Mensaje del cliente</h3>
<div class="mensaje"><?= esc($solicitud['mensaje'] ?? '') ?></div>

<?php if (
    $solicitud['estado'] === 'pendiente' &&
    $abogado['estado_aprobacion'] === 'aprobado'
): ?>
<div class="acciones">
<form method="post">
<input type="hidden" name="csrf" value="<?= esc(csrf_token()) ?>">
<input type="hidden" name="id_solicitud"
value="<?= (int)$solicitud['id_solicitud'] ?>">
<input type="hidden" name="accion" value="aceptar">
<button type="submit">Aceptar solicitud</button>
</form>

<form method="post">
<input type="hidden" name="csrf" value="<?= esc(csrf_token()) ?>">
<input type="hidden" name="id_solicitud"
value="<?= (int)$solicitud['id_solicitud'] ?>">
<input type="hidden" name="accion" value="rechazar">
<button class="rechazar" type="submit"
onclick="return confirm('¿Rechazar esta solicitud?')">
Rechazar solicitud
</button>
</form>
</div>
<?php endif; ?>

<?php if (
    $solicitud['estado'] === 'aceptada' &&
    $abogado['estado_aprobacion'] === 'aprobado'
): ?>
<form method="post" onsubmit="return confirm('¿Confirmas que el servicio fue realizado?')">
<input type="hidden" name="csrf" value="<?= esc(csrf_token()) ?>">
<input type="hidden" name="id_solicitud" value="<?= (int)$solicitud['id_solicitud'] ?>">
<input type="hidden" name="accion" value="finalizar">
<button type="submit">Finalizar servicio</button>
</form>
<?php endif; ?>

</section>
<?php endforeach; ?>
</main>
<footer class="lc-footer">LegalConecta · Plataforma de servicios jurídicos</footer>
</body>
</html>