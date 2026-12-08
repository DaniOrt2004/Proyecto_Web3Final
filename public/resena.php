<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/shared/auth.php';

$usuario = exigir_usuario('cliente');
$pdo = db();

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$id) {
    http_response_code(400);
    exit('Solicitud no válida.');
}

$stmt = $pdo->prepare("
    SELECT sol.id_solicitud, sol.estado, s.titulo,
           u.nombre, u.apellido,
           r.id_resena, r.calificacion, r.comentario
    FROM solicitudes sol
    JOIN clientes c ON c.id_cliente = sol.id_cliente
    JOIN servicios s ON s.id_servicio = sol.id_servicio
    JOIN abogados a ON a.id_abogado = s.id_abogado
    JOIN usuarios u ON u.id_usuario = a.id_usuario
    LEFT JOIN resenas r ON r.id_solicitud = sol.id_solicitud
    WHERE sol.id_solicitud = ?
      AND c.id_usuario = ?
    LIMIT 1
");

$stmt->execute([$id, $usuario['id_usuario']]);
$solicitud = $stmt->fetch();

if (!$solicitud) {
    http_response_code(404);
    exit('Solicitud no encontrada.');
}

if ($solicitud['estado'] !== 'finalizada') {
    http_response_code(403);
    exit('Solo puedes calificar servicios finalizados.');
}

$error = '';
$exito = ($_GET['guardado'] ?? '') === '1';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    if ($solicitud['id_resena'] !== null) {
        $error = 'Esta solicitud ya tiene una reseña.';
    } else {
        $calificacion = filter_input(
            INPUT_POST,
            'calificacion',
            FILTER_VALIDATE_INT
        );

        $comentario = trim((string)($_POST['comentario'] ?? ''));

        if (!$calificacion || $calificacion < 1 || $calificacion > 5) {
            $error = 'Selecciona una calificación de 1 a 5.';
        } elseif (mb_strlen($comentario) > 1000) {
            $error = 'El comentario no debe superar 1000 caracteres.';
        } else {
            try {
                $stmt = $pdo->prepare("
                    INSERT INTO resenas
                    (id_solicitud, calificacion, comentario)
                    SELECT sol.id_solicitud, ?, ?
                    FROM solicitudes sol
                    JOIN clientes c ON c.id_cliente = sol.id_cliente
                    WHERE sol.id_solicitud = ?
                      AND c.id_usuario = ?
                      AND sol.estado = 'finalizada'
                      AND NOT EXISTS (
                          SELECT 1 FROM resenas r
                          WHERE r.id_solicitud = sol.id_solicitud
                      )
                ");

                $stmt->execute([
                    $calificacion,
                    $comentario === '' ? null : $comentario,
                    $id,
                    $usuario['id_usuario']
                ]);

                if ($stmt->rowCount() === 1) {
                    header(
                        'Location: /resena.php?id=' . $id . '&guardado=1',
                        true,
                        303
                    );
                    exit;
                }

                $error = 'La solicitud ya fue calificada o no está disponible.';
            } catch (Throwable $e) {
                error_log($e->getMessage());
                $error = 'No se pudo guardar la reseña.';
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Calificar servicio | LegalConecta</title>
<style>
*{box-sizing:border-box}
body{margin:0;background:#f4f6f9;color:#172b4d;font-family:Arial,sans-serif}
header{padding:22px 8%;background:#172b4d}
header a{color:#fff;text-decoration:none;font-size:24px;font-weight:bold}
main{max-width:700px;margin:45px auto;padding:0 20px}
.card{background:white;padding:30px;border:1px solid #e1e6ee;border-radius:14px}
h1{margin-top:0}
p{line-height:1.6}
a{color:#172b4d}
label{display:block;margin-top:22px;font-weight:bold}
select,textarea{width:100%;margin-top:9px;padding:13px;border:1px solid #cbd5e1;border-radius:8px;font:inherit}
textarea{min-height:140px;resize:vertical}
button{margin-top:24px;padding:14px 22px;background:#d5b77b;color:#172b4d;border:0;border-radius:8px;font-weight:bold;cursor:pointer}
.alert{padding:14px;margin-bottom:18px;border-radius:8px}
.error{background:#fee2e2;color:#991b1b}
.success{background:#dcfce7;color:#166534}
.resena{background:#f8fafc;padding:18px;border-radius:8px;white-space:pre-wrap}
</style>
<link rel="stylesheet" href="/assets/interfaz.css">
</head>
<body>
<?php render_menu_publico(usuario_actual()); ?>
<main>
<p><a href="/mis-solicitudes.php">Volver a mis solicitudes</a></p>

<section class="card">
<h1>Calificar servicio jurídico</h1>

<?php if ($exito): ?>
<div class="alert success">Tu reseña se guardó correctamente.</div>
<?php endif; ?>

<?php if ($error): ?>
<div class="alert error"><?= esc($error) ?></div>
<?php endif; ?>

<h2><?= esc($solicitud['titulo']) ?></h2>
<p><strong>Abogado:</strong>
<?= esc($solicitud['nombre'] . ' ' . $solicitud['apellido']) ?></p>

<?php if ($solicitud['id_resena'] !== null): ?>
<h3>Tu calificación</h3>
<p><strong><?= (int)$solicitud['calificacion'] ?> de 5 estrellas</strong></p>
<div class="resena"><?= esc($solicitud['comentario'] ?? 'Sin comentario.') ?></div>
<p>Este servicio ya fue calificado.</p>
<?php else: ?>

<p>Valora la atención recibida. Solo puedes enviar una reseña por servicio finalizado.</p>

<form method="post">
<input type="hidden" name="csrf" value="<?= esc(csrf_token()) ?>">

<label for="calificacion">Calificación</label>
<select id="calificacion" name="calificacion" required>
<option value="">Selecciona una puntuación</option>
<option value="5">5 estrellas - Excelente</option>
<option value="4">4 estrellas - Muy buena</option>
<option value="3">3 estrellas - Buena</option>
<option value="2">2 estrellas - Regular</option>
<option value="1">1 estrella - Mala</option>
</select>

<label for="comentario">Comentario (opcional)</label>
<textarea id="comentario" name="comentario" maxlength="1000"
placeholder="Escribe tu opinión sobre la atención recibida"></textarea>

<button type="submit">Enviar calificación</button>
</form>
<?php endif; ?>
</section>
</main>
<footer class="lc-footer">LegalConecta · Plataforma de servicios jurídicos</footer>
</body>
</html>