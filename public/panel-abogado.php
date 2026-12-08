<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/shared/auth.php';

$usuario = exigir_usuario('abogado');

$stmt = db()->prepare('
    SELECT id_abogado, numero_matricula, descripcion,
           experiencia_anios, telefono_profesional,
           ciudad, estado_aprobacion
    FROM abogados
    WHERE id_usuario = ?
    LIMIT 1
');
$stmt->execute([$usuario['id_usuario']]);
$perfil = $stmt->fetch();

if (!$perfil) {
    http_response_code(403);
    exit('No se encontró el perfil profesional.');
}

$stmt = db()->prepare('
    SELECT COUNT(*)
    FROM servicios
    WHERE id_abogado = ?
');
$stmt->execute([$perfil['id_abogado']]);
$totalServicios = (int)$stmt->fetchColumn();

$estado = $perfil['estado_aprobacion'];
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Panel del abogado | LegalConecta</title>
<style>
*{box-sizing:border-box}
body{margin:0;background:#f4f6f9;color:#172b4d;font-family:Arial,sans-serif}
header{background:#172b4d;color:white;padding:18px 7%;display:flex;align-items:center;justify-content:space-between;gap:15px;flex-wrap:wrap}
.logo{font-weight:bold;font-size:24px}
button{background:#d5b77b;border:0;border-radius:7px;padding:11px 18px;font-weight:bold;cursor:pointer}
main{max-width:1050px;margin:40px auto;padding:0 20px}
h1{font-size:30px}
.muted{color:#65748a}
.card{background:white;padding:27px;border:1px solid #e3e8f0;border-radius:12px;margin-top:20px;box-shadow:0 4px 18px #172b4d09}
.estado{display:inline-block;padding:9px 15px;border-radius:22px;font-weight:bold;background:#fef3c7;color:#92400e}
.aprobado{background:#dcfce7;color:#166534}
.rechazado{background:#fee2e2;color:#991b1b}
</style>
<link rel="stylesheet" href="/assets/interfaz.css">
</head>
<body>
<?php render_menu_publico(usuario_actual()); ?>

<main>

<nav style="display:flex;gap:12px;flex-wrap:wrap;margin-bottom:30px">

<a href="/editar-perfil.php"
style="background:#d5b77b;color:#172b4d;padding:13px 20px;border-radius:8px;text-decoration:none;font-weight:bold">
Editar perfil
</a>

<a href="/servicios-abogado.php"
style="background:#172b4d;color:white;padding:13px 20px;border-radius:8px;text-decoration:none;font-weight:bold">
Mis servicios
</a>

<a href="/solicitudes-abogado.php"
style="background:#172b4d;color:white;padding:13px 20px;border-radius:8px;text-decoration:none;font-weight:bold">
Solicitudes recibidas
</a>

<a href="/resenas-abogado.php"
style="background:#d5b77b;color:#172b4d;padding:13px 20px;border-radius:8px;text-decoration:none;font-weight:bold">
Mis reseñas
</a>

</nav>
<section class="lc-hero"><h1>Bienvenido, <?= esc($usuario['nombre']) ?></h1>
<p class="muted">Panel profesional del abogado</p></section>

<section class="card">
<h2>Estado de verificación</h2>
<span class="estado <?= esc($estado) ?>">
<?= esc(ucfirst($estado)) ?>
</span>

<?php if ($estado === 'pendiente'): ?>
<p>Tu registro está pendiente de revisión por el administrador.</p>
<?php elseif ($estado === 'rechazado'): ?>
<p>Tu solicitud de aprobación fue rechazada. Revisa tus datos con el administrador.</p>
<?php else: ?>
<p>Tu perfil profesional está aprobado.</p>
<?php endif; ?>
</section>

<section class="card">
<h2>Mi perfil profesional</h2>
<p><strong>Nombre:</strong> <?= esc($usuario['nombre'].' '.$usuario['apellido']) ?></p>
<p><strong>Correo:</strong> <?= esc($usuario['correo']) ?></p>
<p><strong>Matrícula:</strong> <?= esc($perfil['numero_matricula']) ?></p>
<p><strong>Ciudad:</strong> <?= esc($perfil['ciudad'] ?? 'No indicada') ?></p>
<p><strong>Teléfono:</strong> <?= esc($perfil['telefono_profesional'] ?? 'No registrado') ?></p>
<p><strong>Experiencia:</strong> <?= (int)$perfil['experiencia_anios'] ?> años</p>
<p><strong>Servicios registrados:</strong> <?= $totalServicios ?></p>
</section>

<?php if ($estado !== 'aprobado'): ?>
<section class="card">
<p>La publicación de servicios se habilitará cuando tu cuenta sea aprobada.</p>
</section>
<?php endif; ?>
</main>
<footer class="lc-footer">LegalConecta · Plataforma de servicios jurídicos</footer>
</body>
</html>