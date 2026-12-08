<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/shared/auth.php';

$usuario = exigir_usuario('cliente');
$pdo = db();

$idServicio = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$idServicio) {
    http_response_code(400);
    exit('Servicio no válido.');
}

$stmt = $pdo->prepare("
    SELECT s.id_servicio, s.titulo, s.descripcion,
           s.precio_referencial, u.nombre, u.apellido
    FROM servicios s
    JOIN abogados a ON a.id_abogado = s.id_abogado
    JOIN usuarios u ON u.id_usuario = a.id_usuario
    WHERE s.id_servicio = ?
      AND s.estado = 'activo'
      AND a.estado_aprobacion = 'aprobado'
      AND u.estado = 'activo'
    LIMIT 1
");

$stmt->execute([$idServicio]);
$servicio = $stmt->fetch();

if (!$servicio) {
    http_response_code(404);
    exit('Este servicio no está disponible.');
}

$stmt = $pdo->prepare(
    'SELECT id_cliente FROM clientes WHERE id_usuario = ? LIMIT 1'
);
$stmt->execute([$usuario['id_usuario']]);
$idCliente = $stmt->fetchColumn();

if (!$idCliente) {
    http_response_code(403);
    exit('No se encontró tu perfil de cliente.');
}

$error = '';
$exito = isset($_GET['enviado']) && $_GET['enviado'] === '1';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $mensaje = trim((string)($_POST['mensaje'] ?? ''));

    if ($mensaje === '' || mb_strlen($mensaje) > 2000) {
        $error = 'Escribe un mensaje de máximo 2000 caracteres.';
    } else {
        try {
            $stmt = $pdo->prepare("
                SELECT COUNT(*)
                FROM solicitudes
                WHERE id_cliente = ?
                  AND id_servicio = ?
                  AND estado = 'pendiente'
            ");
            $stmt->execute([$idCliente, $idServicio]);

            if ((int)$stmt->fetchColumn() > 0) {
                $error = 'Ya tienes una solicitud pendiente para este servicio.';
            } else {
                $stmt = $pdo->prepare("
                    INSERT INTO solicitudes
                    (id_cliente, id_servicio, mensaje, estado)
                    SELECT ?, s.id_servicio, ?, 'pendiente'
                    FROM servicios s
                    JOIN abogados a ON a.id_abogado = s.id_abogado
                    JOIN usuarios u ON u.id_usuario = a.id_usuario
                    WHERE s.id_servicio = ?
                      AND s.estado = 'activo'
                      AND a.estado_aprobacion = 'aprobado'
                      AND u.estado = 'activo'
                ");

                $stmt->execute([$idCliente, $mensaje, $idServicio]);

                if ($stmt->rowCount() !== 1) {
                    $error = 'El servicio ya no está disponible.';
                } else {
                    header(
                        'Location: /solicitar-servicio.php?id=' .
                        $idServicio . '&enviado=1',
                        true,
                        303
                    );
                    exit;
                }
            }
        } catch (Throwable $e) {
            error_log($e->getMessage());
            $error = 'No se pudo enviar la solicitud.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Solicitar servicio | LegalConecta</title>
<style>
*{box-sizing:border-box}
body{margin:0;background:#f4f6f9;color:#172b4d;font-family:Arial,sans-serif}
header{background:#172b4d;color:white;padding:22px 8%}
header a{color:white;text-decoration:none;font-size:24px;font-weight:bold}
main{max-width:750px;margin:45px auto;padding:0 20px}
.card{background:white;padding:32px;border-radius:14px;border:1px solid #e1e6ee}
h1{margin-top:0}
p{line-height:1.6}
label{display:block;font-weight:bold;margin-top:24px}
textarea{width:100%;min-height:145px;padding:14px;margin-top:9px;border:1px solid #cbd5e1;border-radius:8px;font:inherit;resize:vertical}
button{background:#d5b77b;color:#172b4d;border:0;padding:14px 24px;border-radius:8px;font-weight:bold;cursor:pointer;margin-top:20px}
a{color:#172b4d}
.alert{padding:14px;border-radius:8px;margin-bottom:20px}
.error{background:#fee2e2;color:#991b1b}
.success{background:#dcfce7;color:#166534}
</style>
<link rel="stylesheet" href="/assets/interfaz.css">
</head>
<body>
<?php render_menu_publico(usuario_actual()); ?>
<main>
<p><a href="/panel-cliente.php">Volver a mi panel</a></p>

<section class="card">
<h1>Solicitar servicio jurídico</h1>

<?php if ($exito): ?>
<div class="alert success">
Tu solicitud fue enviada correctamente y está pendiente de respuesta.
</div>
<?php endif; ?>

<?php if ($error): ?>
<div class="alert error"><?= esc($error) ?></div>
<?php endif; ?>

<h2><?= esc($servicio['titulo']) ?></h2>
<p><?= esc($servicio['descripcion']) ?></p>

<p><strong>Abogado:</strong>
<?= esc($servicio['nombre'].' '.$servicio['apellido']) ?>
</p>

<?php if ($servicio['precio_referencial'] !== null): ?>
<p><strong>Precio referencial:</strong>
Bs <?= esc($servicio['precio_referencial']) ?>
</p>
<?php endif; ?>

<form method="post">
<input type="hidden" name="csrf" value="<?= esc(csrf_token()) ?>">

<label for="mensaje">Describe tu consulta jurídica</label>
<textarea
 id="mensaje"
 name="mensaje"
 maxlength="2000"
 required
 placeholder="Explica brevemente qué asesoramiento necesitas..."
><?= esc($_POST['mensaje'] ?? '') ?></textarea>

<button type="submit">Enviar solicitud</button>
</form>
</section>
</main>
<footer class="lc-footer">LegalConecta · Plataforma de servicios jurídicos</footer>
</body>
</html>