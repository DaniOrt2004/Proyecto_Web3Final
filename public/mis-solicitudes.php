<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/shared/auth.php';

$usuario = exigir_usuario('cliente');

$stmt = db()->prepare(
    'SELECT id_cliente
     FROM clientes
     WHERE id_usuario = ?
     LIMIT 1'
);
$stmt->execute([$usuario['id_usuario']]);
$idCliente = $stmt->fetchColumn();

if (!$idCliente) {
    http_response_code(403);
    exit('No se encontró tu perfil de cliente.');
}

$stmt = db()->prepare(
    'SELECT sol.id_solicitud, sol.mensaje,
            sol.estado, sol.fecha_solicitud,
            s.titulo AS servicio, s.precio_referencial,
            u.nombre AS abogado_nombre,
            u.apellido AS abogado_apellido,
            a.ciudad
     FROM solicitudes sol
     INNER JOIN servicios s ON s.id_servicio = sol.id_servicio
     INNER JOIN abogados a ON a.id_abogado = s.id_abogado
     INNER JOIN usuarios u ON u.id_usuario = a.id_usuario
     WHERE sol.id_cliente = ?
     ORDER BY sol.fecha_solicitud DESC, sol.id_solicitud DESC'
);
$stmt->execute([$idCliente]);
$solicitudes = $stmt->fetchAll();

$pendientes = 0;
$aceptadas = 0;
$finalizadas = 0;

foreach ($solicitudes as $solicitud) {
    if ($solicitud['estado'] === 'pendiente') {
        $pendientes++;
    } elseif ($solicitud['estado'] === 'aceptada') {
        $aceptadas++;
    } elseif ($solicitud['estado'] === 'finalizada') {
        $finalizadas++;
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Mis solicitudes | LegalConecta</title>
<style>
*{box-sizing:border-box}
body{
    margin:0;
    font-family:Arial,sans-serif;
    background:#f4f6f9;
    color:#172b4d;
}
header{
    background:#172b4d;
    color:white;
    padding:22px 8%;
}
header a{
    color:white;
    text-decoration:none;
    font-size:24px;
    font-weight:bold;
}
main{
    max-width:1100px;
    margin:40px auto;
    padding:0 20px;
}
h1{font-size:32px;margin-bottom:10px}
h2{font-size:22px}
.muted{color:#64748b;line-height:1.6}
.volver{
    color:#172b4d;
    display:inline-block;
    margin-bottom:20px;
}
.resumen{
    display:grid;
    grid-template-columns:repeat(auto-fit,minmax(180px,1fr));
    gap:18px;
    margin:28px 0;
}
.card{
    background:white;
    padding:26px;
    border:1px solid #e1e6ee;
    border-radius:13px;
    margin-bottom:20px;
}
.numero{
    font-size:32px;
    font-weight:bold;
    margin-top:10px;
}
.estado{
    display:inline-block;
    padding:8px 14px;
    border-radius:20px;
    font-weight:bold;
    font-size:14px;
    background:#fef3c7;
    color:#92400e;
}
.aceptada{background:#dcfce7;color:#166534}
.rechazada{background:#fee2e2;color:#991b1b}
.finalizada{background:#dbeafe;color:#1e40af}
.mensaje{
    white-space:pre-wrap;
    background:#f8fafc;
    padding:16px;
    border-radius:8px;
    line-height:1.6;
    overflow-wrap:anywhere;
}
.info{line-height:1.8}
</style>
<link rel="stylesheet" href="/assets/interfaz.css">
</head>
<body>

<?php render_menu_publico(usuario_actual()); ?>

<main>
<a class="volver" href="/panel-cliente.php">Volver a mi panel</a>

<h1>Mis solicitudes</h1>
<p class="muted">
Consulta el estado de los servicios jurídicos que has solicitado.
</p>

<div class="resumen">
<div class="card">
<div class="muted">Total de solicitudes</div>
<div class="numero"><?= count($solicitudes) ?></div>
</div>
<div class="card">
<div class="muted">Pendientes</div>
<div class="numero"><?= $pendientes ?></div>
</div>
<div class="card">
<div class="muted">Aceptadas</div>
<div class="numero"><?= $aceptadas ?></div>
</div>
<div class="card">
<div class="muted">Finalizadas</div>
<div class="numero"><?= $finalizadas ?></div>
</div>
</div>

<?php if (!$solicitudes): ?>
<section class="card">
<h2>No tienes solicitudes todavía</h2>
<p class="muted">
Explora los servicios jurídicos disponibles y envía tu primera consulta.
</p>
<a href="/panel-cliente.php">Ver servicios</a>
</section>
<?php endif; ?>

<?php foreach ($solicitudes as $solicitud): ?>
<section class="card">

<h2><?= esc($solicitud['servicio']) ?></h2>

<p>
<strong>Estado:</strong>
<span class="estado <?= esc($solicitud['estado']) ?>">
<?= esc(ucfirst($solicitud['estado'])) ?>
</span>
</p>

<div class="info">
<div>
<strong>Abogado:</strong>
<?= esc($solicitud['abogado_nombre'].' '.$solicitud['abogado_apellido']) ?>
</div>

<div>
<strong>Ciudad:</strong>
<?= esc($solicitud['ciudad'] ?? 'No indicada') ?>
</div>

<div>
<strong>Fecha de solicitud:</strong>
<?= esc($solicitud['fecha_solicitud']) ?>
</div>

<?php if ($solicitud['precio_referencial'] !== null): ?>
<div>
<strong>Precio referencial:</strong>
Bs <?= esc($solicitud['precio_referencial']) ?>
</div>
<?php endif; ?>
</div>

<h3>Mi consulta</h3>
<div class="mensaje"><?= esc($solicitud['mensaje'] ?? '') ?></div>

<?php if ($solicitud['estado'] === 'aceptada'): ?>
<p class="muted">
El abogado aceptó tu solicitud. La atención del servicio
todavía no se ha marcado como finalizada.
</p>
<?php elseif ($solicitud['estado'] === 'rechazada'): ?>
<p class="muted">El abogado rechazó esta solicitud.</p>
<?php elseif ($solicitud['estado'] === 'pendiente'): ?>
<p class="muted">Esperando la respuesta del abogado.</p>
<?php endif; ?>

<?php if ($solicitud['estado'] === 'finalizada'): ?>
<p style="margin-top:22px">
<a href="/resena.php?id=<?= (int)$solicitud['id_solicitud'] ?>"
style="display:inline-block;background:#d5b77b;color:#172b4d;padding:13px 22px;border-radius:8px;text-decoration:none;font-weight:bold">
Calificar o ver reseña
</a>
</p>
<?php endif; ?>

</section>
<?php endforeach; ?>

</main>
<footer class="lc-footer">LegalConecta · Plataforma de servicios jurídicos</footer>
</body>
</html>