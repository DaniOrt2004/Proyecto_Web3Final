<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/shared/auth.php';

$usuario = exigir_usuario('abogado');

$stmt = db()->prepare("
    SELECT r.calificacion, r.comentario, r.fecha_resena,
           s.titulo AS servicio
    FROM resenas r
    INNER JOIN solicitudes sol
        ON sol.id_solicitud = r.id_solicitud
    INNER JOIN servicios s
        ON s.id_servicio = sol.id_servicio
    INNER JOIN abogados a
        ON a.id_abogado = s.id_abogado
    WHERE a.id_usuario = ?
    ORDER BY r.fecha_resena DESC, r.id_resena DESC
");

$stmt->execute([$usuario['id_usuario']]);
$resenas = $stmt->fetchAll();

$total = count($resenas);
$promedio = $total > 0
    ? array_sum(array_column($resenas, 'calificacion')) / $total
    : 0;
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Mis reseñas | LegalConecta</title>
<style>
*{box-sizing:border-box}
body{margin:0;background:#f4f6f9;color:#172b4d;font-family:Arial,sans-serif}
header{background:#172b4d;padding:22px 8%}
header a{color:white;font-size:24px;font-weight:bold;text-decoration:none}
main{max-width:1000px;margin:40px auto;padding:0 20px}
h1{font-size:32px}
a{color:#172b4d}
.card{background:white;padding:28px;border:1px solid #e1e6ee;border-radius:13px;margin:20px 0}
.grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:18px}
.numero{font-size:32px;font-weight:bold;color:#172b4d}
.estrellas{color:#ad8435;font-size:21px;font-weight:bold}
.muted{color:#64748b}
.comentario{background:#f8fafc;padding:16px;border-radius:8px;white-space:pre-wrap;overflow-wrap:anywhere}
</style>
<link rel="stylesheet" href="/assets/interfaz.css">
</head>
<body>
<?php render_menu_publico(usuario_actual()); ?>
<main>
<p><a href="/panel-abogado.php">Volver a mi panel</a></p>

<h1>Mis calificaciones y reseñas</h1>
<p class="muted">Opiniones registradas por los clientes.</p>

<div class="grid">
<div class="card">
<h3>Calificación promedio</h3>
<div class="numero"><?= $total ? number_format($promedio, 1) : '—' ?> / 5</div>
</div>
<div class="card">
<h3>Reseñas recibidas</h3>
<div class="numero"><?= $total ?></div>
</div>
</div>

<?php if (!$resenas): ?>
<div class="card">
<p>Todavía no has recibido reseñas.</p>
</div>
<?php endif; ?>

<?php foreach ($resenas as $resena): ?>
<article class="card">
<h2><?= esc($resena['servicio']) ?></h2>
<p class="estrellas">
<?= (int)$resena['calificacion'] ?> de 5 estrellas
</p>
<p class="muted"><?= esc($resena['fecha_resena']) ?></p>
<div class="comentario"><?= esc($resena['comentario'] ?? 'Sin comentario.') ?></div>
</article>
<?php endforeach; ?>
</main>
<footer class="lc-footer">LegalConecta · Plataforma de servicios jurídicos</footer>
</body>
</html>