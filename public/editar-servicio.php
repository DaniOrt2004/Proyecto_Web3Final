<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/shared/auth.php';

$usuario = exigir_usuario('abogado');
$pdo = db();

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$id || $id < 1) {
    http_response_code(400);
    exit('Servicio no válido.');
}

$stmt = $pdo->prepare(
    'SELECT s.id_servicio, s.titulo, s.descripcion,
            s.precio_referencial, s.estado,
            a.estado_aprobacion
     FROM servicios s
     JOIN abogados a ON a.id_abogado = s.id_abogado
     WHERE s.id_servicio = ?
       AND a.id_usuario = ?
     LIMIT 1'
);
$stmt->execute([$id, $usuario['id_usuario']]);
$servicio = $stmt->fetch();

if (!$servicio) {
    http_response_code(404);
    exit('Servicio no encontrado.');
}

$error = '';
$exito = ($_GET['guardado'] ?? '') === '1';
$aprobado = $servicio['estado_aprobacion'] === 'aprobado';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    if (!$aprobado) {
        http_response_code(403);
        exit('Tu perfil debe estar aprobado para modificar servicios.');
    }

    $titulo = trim((string)($_POST['titulo'] ?? ''));
    $descripcion = trim((string)($_POST['descripcion'] ?? ''));
    $precio = trim((string)($_POST['precio'] ?? ''));
    $estado = (string)($_POST['estado'] ?? '');

    if ($titulo === '' || mb_strlen($titulo) > 150) {
        $error = 'Ingresa un título válido de máximo 150 caracteres.';
    } elseif ($descripcion === '' || mb_strlen($descripcion) > 5000) {
        $error = 'Ingresa una descripción válida de máximo 5000 caracteres.';
    } elseif (
        $precio !== '' &&
        (!is_numeric($precio) || (float)$precio < 0 ||
         (float)$precio > 99999999.99)
    ) {
        $error = 'Ingresa un precio válido.';
    } elseif (!in_array($estado, ['activo', 'inactivo'], true)) {
        $error = 'Selecciona un estado válido.';
    } else {
        try {
            $stmt = $pdo->prepare(
                'UPDATE servicios s
                 JOIN abogados a ON a.id_abogado = s.id_abogado
                 SET s.titulo = ?,
                     s.descripcion = ?,
                     s.precio_referencial = ?,
                     s.estado = ?
                 WHERE s.id_servicio = ?
                   AND a.id_usuario = ?
                   AND a.estado_aprobacion = ?'
            );

            $stmt->execute([
                $titulo,
                $descripcion,
                $precio === '' ? null : $precio,
                $estado,
                $id,
                $usuario['id_usuario'],
                'aprobado'
            ]);

            header(
                'Location: /editar-servicio.php?id=' .
                $id . '&guardado=1',
                true,
                303
            );
            exit;
        } catch (Throwable $e) {
            error_log($e->getMessage());
            $error = 'No se pudieron guardar los cambios.';
        }
    }

    $servicio['titulo'] = $titulo;
    $servicio['descripcion'] = $descripcion;
    $servicio['precio_referencial'] = $precio;
    $servicio['estado'] = $estado;
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Editar servicio | LegalConecta</title>
<style>
*{box-sizing:border-box}
body{margin:0;font-family:Arial,sans-serif;background:#f4f6f9;color:#172b4d}
header{background:#172b4d;padding:22px 7%}
header a{color:white;text-decoration:none;font-size:24px;font-weight:bold}
main{max-width:800px;margin:40px auto;padding:0 20px}
.card{background:white;border:1px solid #e2e8f0;border-radius:14px;padding:30px}
h1{margin-top:0}
label{display:block;font-weight:bold;margin-top:20px}
input,textarea,select{display:block;width:100%;margin-top:8px;padding:13px;border:1px solid #cbd5e1;border-radius:8px;font:inherit}
textarea{min-height:150px;resize:vertical}
button{margin-top:25px;padding:14px 22px;background:#d5b77b;color:#172b4d;border:0;border-radius:8px;font-weight:bold;cursor:pointer}
.muted{color:#64748b;line-height:1.6}
.alert{padding:14px;margin-bottom:20px;border-radius:8px}
.success{background:#dcfce7;color:#166534}
.error{background:#fee2e2;color:#991b1b}
a{color:#172b4d}
</style>
<link rel="stylesheet" href="/assets/interfaz.css">
</head>
<body>
<?php render_menu_publico(usuario_actual()); ?>
<main>
<p><a href="/servicios-abogado.php">Volver a mis servicios</a></p>

<section class="card">
<h1>Editar servicio jurídico</h1>
<p class="muted">
Modifica tu publicación o cambia su disponibilidad.
</p>

<?php if ($exito): ?>
<div class="alert success">Servicio actualizado correctamente.</div>
<?php endif; ?>

<?php if ($error): ?>
<div class="alert error"><?= esc($error) ?></div>
<?php endif; ?>

<?php if (!$aprobado): ?>
<p>Tu perfil debe estar aprobado para modificar servicios.</p>
<?php else: ?>
<form method="post">
<input type="hidden" name="csrf" value="<?= esc(csrf_token()) ?>">

<label>Título
<input type="text" name="titulo" maxlength="150" required
value="<?= esc($servicio['titulo']) ?>">
</label>

<label>Descripción
<textarea name="descripcion" maxlength="5000" required><?= esc($servicio['descripcion']) ?></textarea>
</label>

<label>Precio referencial (Bs)
<input type="number" name="precio" min="0" max="99999999.99"
step="0.01"
value="<?= esc($servicio['precio_referencial'] ?? '') ?>">
</label>

<label>Estado del servicio
<select name="estado" required>
<option value="activo"
<?= $servicio['estado'] === 'activo' ? 'selected' : '' ?>>
Activo: visible para los clientes
</option>
<option value="inactivo"
<?= $servicio['estado'] === 'inactivo' ? 'selected' : '' ?>>
Inactivo: oculto para los clientes
</option>
</select>
</label>

<button type="submit">Guardar cambios</button>
</form>
<?php endif; ?>
</section>
</main>
<footer class="lc-footer">LegalConecta · Plataforma de servicios jurídicos</footer>
</body>
</html>