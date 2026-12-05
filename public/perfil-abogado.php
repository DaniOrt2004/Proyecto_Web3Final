<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/admin/app/bootstrap.php';

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$id || $id < 1) {
    http_response_code(400);
    exit('Identificador de abogado no válido.');
}

$stmt = db()->prepare("
    SELECT a.id_abogado, a.descripcion, a.experiencia_anios,
           a.ciudad, u.nombre, u.apellido
    FROM abogados a
    INNER JOIN usuarios u ON u.id_usuario = a.id_usuario
    WHERE a.id_abogado = ?
      AND a.estado_aprobacion = 'aprobado'
      AND u.estado = 'activo'
    LIMIT 1
");

$stmt->execute([$id]);
$abogado = $stmt->fetch();

if (!$abogado) {
    http_response_code(404);
    exit('Este abogado no está disponible.');
}

$stmt = db()->prepare("
    SELECT e.nombre
    FROM abogado_especialidad ae
    JOIN especialidades e ON e.id_especialidad = ae.id_especialidad
    WHERE ae.id_abogado = ? AND e.estado = 'activo'
    ORDER BY e.nombre
");
$stmt->execute([$id]);
$especialidades = $stmt->fetchAll(PDO::FETCH_COLUMN);

$stmt = db()->prepare("
    SELECT id_servicio, titulo, descripcion, precio_referencial
    FROM servicios
    WHERE id_abogado = ? AND estado = 'activo'
    ORDER BY fecha_publicacion DESC
");
$stmt->execute([$id]);
$servicios = $stmt->fetchAll();

$stmt = db()->prepare("
    SELECT r.calificacion, r.comentario, r.fecha_resena,
           s.titulo AS servicio
    FROM resenas r
    JOIN solicitudes sol ON sol.id_solicitud = r.id_solicitud
    JOIN servicios s ON s.id_servicio = sol.id_servicio
    WHERE s.id_abogado = ?
    ORDER BY r.fecha_resena DESC, r.id_resena DESC
");
$stmt->execute([$id]);
$resenas = $stmt->fetchAll();

$totalResenas = count($resenas);
$promedio = $totalResenas
    ? array_sum(array_column($resenas, 'calificacion')) / $totalResenas
    : null;
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= esc($abogado['nombre'].' '.$abogado['apellido']) ?> | LegalConecta</title>
<style>
*{box-sizing:border-box}
body{margin:0;font-family:Arial,sans-serif;background:#f4f6f9;color:#172b4d}
header{background:#172b4d;padding:22px 7%;display:flex;justify-content:space-between;gap:15px;align-items:center;flex-wrap:wrap}
header a{color:white;text-decoration:none;font-weight:bold}
.logo{font-size:25px}
nav{display:flex;gap:20px;flex-wrap:wrap}
main{max-width:1100px;margin:35px auto;padding:0 20px}
.volver{display:inline-block;margin-bottom:22px;color:#172b4d}
.card{background:white;padding:30px;border:1px solid #e2e8f0;border-radius:14px;margin-bottom:22px}
h1{font-size:34px;margin:0 0 12px}
h2{font-size:23px}
.muted{color:#64748b;line-height:1.7}
.grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(270px,1fr));gap:18px}
.etiqueta{display:inline-block;background:#edf1f7;padding:9px 14px;border-radius:25px;margin:5px 7px 5px 0;font-size:14px}
.calificacion{font-size:22px;color:#9b742c;font-weight:bold}
.servicio{border-top:1px solid #e2e8f0;padding:20px 0}
.servicio:first-child{border-top:0}
.precio{color:#876321;font-weight:bold}
.boton{display:inline-block;background:#d5b77b;color:#172b4d;text-decoration:none;padding:13px 20px;border-radius:8px;font-weight:bold;margin-top:10px}
.resena{background:#f8fafc;padding:17px;border-radius:10px;margin-top:15px}
.comentario{white-space:pre-wrap;overflow-wrap:anywhere}
@media(max-width:600px){.card{padding:22px}h1{font-size:28px}}
</style>
</head>
<body>
<header>
<a class="logo" href="/">LegalConecta</a>
<nav>
<a href="/">Inicio</a>
<a href="/login.php">Iniciar sesión</a>
<a href="/registro.php">Registrarse</a>
</nav>
</header>

<main>
<a class="volver" href="/#abogados">Volver a buscar abogados</a>

<section class="card">
<h1><?= esc($abogado['nombre'].' '.$abogado['apellido']) ?></h1>

<p class="muted">Perfil profesional verificado por LegalConecta</p>

<p><strong>Ciudad:</strong> <?= esc($abogado['ciudad'] ?? 'No indicada') ?></p>
<p><strong>Experiencia:</strong> <?= (int)$abogado['experiencia_anios'] ?> años</p>

<?php if ($promedio !== null): ?>
<p class="calificacion">
★ <?= number_format($promedio, 1) ?> / 5
</p>
<p class="muted"><?= $totalResenas ?> reseña(s) recibida(s)</p>
<?php else: ?>
<p class="muted">Todavía no tiene calificaciones.</p>
<?php endif; ?>

<?php if (!empty($abogado['descripcion'])): ?>
<h2>Sobre el abogado</h2>
<p class="muted"><?= nl2br(esc($abogado['descripcion'])) ?></p>
<?php endif; ?>
</section>

<section class="card">
<h2>Especialidades jurídicas</h2>

<?php if (!$especialidades): ?>
<p class="muted">Aún no se registraron especialidades.</p>
<?php else: ?>
<?php foreach ($especialidades as $especialidad): ?>
<span class="etiqueta"><?= esc($especialidad) ?></span>
<?php endforeach; ?>
<?php endif; ?>
</section>

<section class="card">
<h2>Servicios jurídicos</h2>

<?php if (!$servicios): ?>
<p class="muted">Este abogado todavía no tiene servicios activos publicados.</p>
<?php else: ?>
<?php foreach ($servicios as $servicio): ?>
<article class="servicio">
<h3><?= esc($servicio['titulo']) ?></h3>
<p class="muted"><?= nl2br(esc($servicio['descripcion'])) ?></p>

<?php if ($servicio['precio_referencial'] !== null): ?>
<p class="precio">Precio referencial: Bs <?= esc($servicio['precio_referencial']) ?></p>
<?php endif; ?>

<a class="boton"
href="/solicitar-servicio.php?id=<?= (int)$servicio['id_servicio'] ?>">
Solicitar servicio
</a>
</article>
<?php endforeach; ?>
<?php endif; ?>
</section>

<section class="card">
<h2>Opiniones de clientes</h2>

<?php if (!$resenas): ?>
<p class="muted">Todavía no existen reseñas para este abogado.</p>
<?php else: ?>
<?php foreach ($resenas as $resena): ?>
<div class="resena">
<strong>★ <?= (int)$resena['calificacion'] ?> / 5</strong>
<p class="muted"><?= esc($resena['servicio']) ?></p>
<p class="comentario"><?= esc($resena['comentario'] ?? 'Sin comentario.') ?></p>
</div>
<?php endforeach; ?>
<?php endif; ?>
</section>
</main>
</body>
</html>