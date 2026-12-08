<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/shared/auth.php';

$usuario = exigir_usuario('abogado');

$stmt = db()->prepare(
    'SELECT id_abogado, estado_aprobacion
     FROM abogados
     WHERE id_usuario = ?
     LIMIT 1'
);
$stmt->execute([$usuario['id_usuario']]);
$abogado = $stmt->fetch();

if (!$abogado) {
    http_response_code(403);
    exit('Perfil profesional no encontrado.');
}

$aprobado = $abogado['estado_aprobacion'] === 'aprobado';
$error = '';
$exito = isset($_GET['creado']) && $_GET['creado'] === '1';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    if (!$aprobado) {
        http_response_code(403);
        exit('Tu perfil debe estar aprobado para publicar servicios.');
    }

    $titulo = trim((string)($_POST['titulo'] ?? ''));
    $descripcion = trim((string)($_POST['descripcion'] ?? ''));
    $precioTexto = trim((string)($_POST['precio'] ?? ''));

    if ($titulo === '' || mb_strlen($titulo) > 150) {
        $error = 'El título es obligatorio y debe tener máximo 150 caracteres.';
    } elseif ($descripcion === '' || mb_strlen($descripcion) > 5000) {
        $error = 'La descripción es obligatoria y debe tener máximo 5000 caracteres.';
    } elseif (
        $precioTexto !== '' &&
        (!is_numeric($precioTexto) || (float)$precioTexto < 0 || (float)$precioTexto > 99999999.99)
    ) {
        $error = 'Ingresa un precio válido.';
    } else {
        try {
            $stmt = db()->prepare(
                "INSERT INTO servicios
                 (id_abogado, titulo, descripcion, precio_referencial, estado)
                 SELECT id_abogado, ?, ?, ?, 'activo'
                 FROM abogados
                 WHERE id_abogado = ?
                   AND id_usuario = ?
                   AND estado_aprobacion = 'aprobado'"
            );

            $stmt->execute([
                $titulo,
                $descripcion,
                $precioTexto === '' ? null : $precioTexto,
                $abogado['id_abogado'],
                $usuario['id_usuario']
            ]);

            if ($stmt->rowCount() !== 1) {
                http_response_code(403);
                exit('Tu perfil ya no está autorizado para publicar.');
            }

            header('Location: /servicios-abogado.php?creado=1', true, 303);
            exit;
        } catch (Throwable $e) {
            error_log($e->getMessage());
            $error = 'No se pudo publicar el servicio.';
        }
    }
}

$stmt = db()->prepare(
    'SELECT id_servicio, titulo, descripcion,
            precio_referencial, estado, fecha_publicacion
     FROM servicios
     WHERE id_abogado = ?
     ORDER BY fecha_publicacion DESC, id_servicio DESC'
);
$stmt->execute([$abogado['id_abogado']]);
$servicios = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Mis servicios | LegalConecta</title>
<style>
*{box-sizing:border-box}
body{margin:0;font-family:Arial,sans-serif;background:#f4f6f9;color:#172b4d}
header{background:#172b4d;color:white;padding:22px 7%}
header a{color:white;text-decoration:none;font-weight:bold}
.logo{font-size:24px}
main{max-width:1000px;margin:40px auto;padding:0 20px}
h1{font-size:31px}
.muted{color:#64748b;line-height:1.6}
.card{background:white;padding:28px;margin:22px 0;border:1px solid #e1e6ee;border-radius:13px}
label{display:block;margin-top:18px;font-weight:bold}
input,textarea{display:block;width:100%;padding:13px;margin-top:8px;border:1px solid #cbd5e1;border-radius:8px;font:inherit}
textarea{min-height:130px;resize:vertical}
button{background:#d5b77b;color:#172b4d;border:0;border-radius:8px;padding:14px 22px;font-weight:bold;margin-top:22px;cursor:pointer}
button:hover{background:#c5a568}
.alert{padding:14px;border-radius:8px;margin-top:20px}
.success{background:#e8f7ed;color:#166534}
.error{background:#fee2e2;color:#991b1b}
.status{display:inline-block;padding:6px 12px;background:#e9eef5;border-radius:20px}
.service{border-top:1px solid #e5e7eb;padding:18px 0}
.service:first-child{border:0}
.price{font-weight:bold;color:#846321}
.edit-link{display:inline-block;background:#d5b77b;color:#172b4d;
padding:11px 18px;border-radius:8px;text-decoration:none;
font-weight:bold}
.edit-link:hover{background:#c5a568}
</style>
<link rel="stylesheet" href="/assets/interfaz.css">
</head>
<body>
<?php render_menu_publico(usuario_actual()); ?>
<main>
<p><a href="/panel-abogado.php">Volver a mi panel</a></p>
<h1>Mis servicios jurídicos</h1>
<p class="muted">
Publica los servicios profesionales que podrán consultar los clientes.
</p>

<?php if ($exito): ?>
<div class="alert success">Servicio publicado correctamente.</div>
<?php endif; ?>

<?php if ($error): ?>
<div class="alert error"><?= esc($error) ?></div>
<?php endif; ?>

<section class="card">
<h2>Publicar un servicio</h2>

<?php if (!$aprobado): ?>
<p>Debes tener tu perfil aprobado para publicar servicios.</p>
<?php else: ?>
<form method="post">
<input type="hidden" name="csrf" value="<?= esc(csrf_token()) ?>">

<label>Título del servicio
<input type="text" name="titulo" maxlength="150" required
placeholder="Ej. Asesoría jurídica en derecho civil">
</label>

<label>Descripción del servicio
<textarea name="descripcion" maxlength="5000" required
placeholder="Explica en qué consiste el servicio"></textarea>
</label>

<label>Precio referencial en bolivianos (Bs)
<input type="number" name="precio" min="0" max="99999999.99"
step="0.01" placeholder="Ej. 150.00">
</label>

<button type="submit">Publicar servicio</button>
</form>
<?php endif; ?>
</section>

<section class="card">
<h2>Servicios publicados</h2>

<?php if (!$servicios): ?>
<p class="muted">Todavía no has registrado servicios.</p>
<?php else: ?>
<?php foreach ($servicios as $servicio): ?>
<article class="service">
<h3><?= esc($servicio['titulo']) ?></h3>
<p><?= nl2br(esc($servicio['descripcion'])) ?></p>
<p><span class="status"><?= esc($servicio['estado']) ?></span></p>
<?php if ($servicio['precio_referencial'] !== null): ?>
<p class="price">Bs <?= esc($servicio['precio_referencial']) ?></p>
<?php endif; ?>

<p>
<a class="edit-link"
href="/editar-servicio.php?id=<?= (int)$servicio['id_servicio'] ?>">
Editar servicio
</a>
</p>
</article>
<?php endforeach; ?>
<?php endif; ?>
</section>
</main>
<footer class="lc-footer">LegalConecta · Plataforma de servicios jurídicos</footer>
</body>
</html>