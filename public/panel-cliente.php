<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/shared/auth.php';

$usuario = exigir_usuario('cliente');

$stmt = db()->prepare('SELECT id_cliente, telefono, direccion FROM clientes WHERE id_usuario = ?');
$stmt->execute([$usuario['id_usuario']]);
$perfil = $stmt->fetch();

$stmt = db()->query("
    SELECT s.id_servicio, s.titulo, s.descripcion, s.precio_referencial,
           u.nombre, u.apellido, a.ciudad
    FROM servicios s
    JOIN abogados a ON a.id_abogado = s.id_abogado
    JOIN usuarios u ON u.id_usuario = a.id_usuario
    WHERE s.estado = 'activo'
      AND a.estado_aprobacion = 'aprobado'
      AND u.estado = 'activo'
    ORDER BY s.fecha_publicacion DESC
    LIMIT 20
");
$servicios = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Panel del cliente | LegalConecta</title>
<style>
*{box-sizing:border-box}
body{margin:0;background:#f4f6f9;color:#172b4d;font-family:Arial,sans-serif}
header{background:#172b4d;color:white;padding:18px 7%;display:flex;align-items:center;justify-content:space-between;gap:15px;flex-wrap:wrap}
.logo{font-size:24px;font-weight:bold}
button{background:#d5b77b;border:0;border-radius:7px;padding:11px 18px;font-weight:bold;cursor:pointer}
main{max-width:1100px;margin:40px auto;padding:0 20px}
h1{font-size:30px}
.muted{color:#65748a}
.grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(270px,1fr));gap:20px;margin-top:22px}
.card{background:white;padding:25px;border:1px solid #e3e8f0;border-radius:12px;box-shadow:0 4px 18px #172b4d09}
.card h3{margin-top:0}
.precio{font-weight:bold;color:#876521}
.etiqueta{display:inline-block;background:#e8edf5;padding:7px 12px;border-radius:20px;font-size:13px}
</style>
<link rel="stylesheet" href="/assets/interfaz.css">
</head>
<body>
<?php render_menu_publico(usuario_actual()); ?>

<main>
<section class="lc-hero"><h1>Bienvenido, <?= esc($usuario['nombre']) ?></h1>
<p class="muted">Panel de cliente</p></section>

<section class="card">
<h2>Mi cuenta</h2>
<p><strong>Nombre:</strong> <?= esc($usuario['nombre'].' '.$usuario['apellido']) ?></p>
<p><strong>Correo:</strong> <?= esc($usuario['correo']) ?></p>
<p><strong>Teléfono:</strong> <?= esc($perfil['telefono'] ?? 'No registrado') ?></p>
</section>

<p style="margin:25px 0">
<a href="/mis-solicitudes.php"
style="display:inline-block;background:#172b4d;color:white;padding:14px 22px;border-radius:8px;text-decoration:none;font-weight:bold">
Mis solicitudes
</a>
</p>

<h2>Servicios jurídicos disponibles</h2>
<p class="muted">Se muestran únicamente servicios activos de abogados aprobados.</p>

<?php if (!$servicios): ?>
<div class="card">
<p>Por el momento no hay servicios publicados disponibles.</p>
</div>
<?php else: ?>
<div class="grid">
<?php foreach ($servicios as $servicio): ?>
<article class="card">
<h3><?= esc($servicio['titulo']) ?></h3>
<p><?= esc($servicio['descripcion']) ?></p>
<p><strong>Abogado:</strong> <?= esc($servicio['nombre'].' '.$servicio['apellido']) ?></p>
<p><strong>Ciudad:</strong> <?= esc($servicio['ciudad'] ?? 'No indicada') ?></p>
<?php if ($servicio['precio_referencial'] !== null): ?>
<p class="precio">Precio referencial: Bs <?= esc($servicio['precio_referencial']) ?></p>
<?php endif; ?>
<p>
<a href="/solicitar-servicio.php?id=<?= (int)$servicio['id_servicio'] ?>"
style="display:inline-block;background:#d5b77b;color:#172b4d;padding:13px 20px;border-radius:8px;text-decoration:none;font-weight:bold;margin-top:12px">
Solicitar servicio
</a>
</p>
</article>
<?php endforeach; ?>
</div>
<?php endif; ?>
</main>
<footer class="lc-footer">LegalConecta · Plataforma de servicios jurídicos</footer>
</body>
</html>