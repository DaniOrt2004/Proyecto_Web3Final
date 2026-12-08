<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/shared/auth.php';

$usuario = exigir_usuario('abogado');
$pdo = db();

$stmt = $pdo->prepare(
    'SELECT id_abogado, numero_matricula, descripcion,
            experiencia_anios, telefono_profesional,
            ciudad, estado_aprobacion
     FROM abogados
     WHERE id_usuario = ?
     LIMIT 1'
);
$stmt->execute([$usuario['id_usuario']]);
$perfil = $stmt->fetch();

if (!$perfil) {
    http_response_code(404);
    exit('Perfil profesional no encontrado.');
}

$stmt = $pdo->query(
    "SELECT id_especialidad, nombre
     FROM especialidades
     WHERE estado = 'activo'
     ORDER BY nombre"
);
$especialidades = $stmt->fetchAll();

$stmt = $pdo->prepare(
    'SELECT id_especialidad
     FROM abogado_especialidad
     WHERE id_abogado = ?'
);
$stmt->execute([$perfil['id_abogado']]);
$seleccionadas = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));

$error = '';
$guardado = ($_GET['guardado'] ?? '') === '1';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $descripcion = trim((string)($_POST['descripcion'] ?? ''));
    $ciudad = trim((string)($_POST['ciudad'] ?? ''));
    $telefono = trim((string)($_POST['telefono'] ?? ''));
    $experiencia = filter_var(
        $_POST['experiencia'] ?? null,
        FILTER_VALIDATE_INT
    );

    $ids = $_POST['especialidades'] ?? [];

    if (!is_array($ids)) {
        $ids = [];
    }

    $idsValidos = array_map(
        'intval',
        array_column($especialidades, 'id_especialidad')
    );

    $seleccionadas = array_values(array_unique(array_map('intval', $ids)));

    if ($ciudad === '' || mb_strlen($ciudad) > 100) {
        $error = 'Ingresa una ciudad válida.';
    } elseif (mb_strlen($telefono) > 20) {
        $error = 'El teléfono es demasiado largo.';
    } elseif (mb_strlen($descripcion) > 2000) {
        $error = 'La descripción no puede superar 2000 caracteres.';
    } elseif ($experiencia === false || $experiencia < 0 || $experiencia > 80) {
        $error = 'Ingresa entre 0 y 80 años de experiencia.';
    } elseif (count(array_diff($seleccionadas, $idsValidos)) > 0) {
        $error = 'Seleccionaste una especialidad no válida.';
    } else {
        try {
            $pdo->beginTransaction();

            $stmt = $pdo->prepare(
                'UPDATE abogados
                 SET descripcion = ?,
                     experiencia_anios = ?,
                     telefono_profesional = ?,
                     ciudad = ?
                 WHERE id_abogado = ? AND id_usuario = ?'
            );

            $stmt->execute([
                $descripcion ?: null,
                $experiencia,
                $telefono ?: null,
                $ciudad,
                $perfil['id_abogado'],
                $usuario['id_usuario']
            ]);

            $stmt = $pdo->prepare(
                'DELETE FROM abogado_especialidad
                 WHERE id_abogado = ?'
            );
            $stmt->execute([$perfil['id_abogado']]);

            $stmt = $pdo->prepare(
                'INSERT INTO abogado_especialidad
                 (id_abogado, id_especialidad)
                 VALUES (?, ?)'
            );

            foreach ($seleccionadas as $idEspecialidad) {
                $stmt->execute([
                    $perfil['id_abogado'],
                    $idEspecialidad
                ]);
            }

            $pdo->commit();

            header('Location: /editar-perfil.php?guardado=1', true, 303);
            exit;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            error_log($e->getMessage());
            $error = 'No se pudieron guardar los cambios.';
        }
    }

    $perfil['descripcion'] = $descripcion;
    $perfil['experiencia_anios'] = $experiencia;
    $perfil['telefono_profesional'] = $telefono;
    $perfil['ciudad'] = $ciudad;
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Editar perfil profesional | LegalConecta</title>
<style>
*{box-sizing:border-box}
body{margin:0;background:#f4f6f9;color:#172b4d;font-family:Arial,sans-serif}
header{background:#172b4d;padding:22px 8%}
header a{color:white;text-decoration:none;font-size:24px;font-weight:bold}
main{max-width:780px;margin:40px auto;padding:0 20px}
.card{background:white;border:1px solid #e2e8f0;border-radius:14px;padding:30px;margin:20px 0}
h1{margin-top:0}
label{display:block;font-weight:bold;margin-top:18px}
input,textarea{width:100%;padding:13px;margin-top:8px;border:1px solid #cbd5e1;border-radius:8px;font:inherit}
textarea{min-height:140px;resize:vertical}
.check{display:flex;gap:10px;align-items:center;margin:12px 0;font-weight:normal}
.check input{width:auto;margin:0}
button{background:#d5b77b;color:#172b4d;border:0;border-radius:8px;padding:14px 22px;font-weight:bold;cursor:pointer;margin-top:22px}
.muted{color:#64748b;line-height:1.6}
.alert{padding:14px;border-radius:8px;margin-bottom:18px}
.success{background:#dcfce7;color:#166534}
.error{background:#fee2e2;color:#991b1b}
a{color:#172b4d}
</style>
<link rel="stylesheet" href="/assets/interfaz.css">
</head>
<body>
<?php render_menu_publico(usuario_actual()); ?>
<main>
<p><a href="/panel-abogado.php">Volver a mi panel</a></p>

<section class="card">
<h1>Editar mi perfil profesional</h1>
<p class="muted">
Actualiza tu información y selecciona tus especialidades jurídicas.
</p>

<?php if ($guardado): ?>
<div class="alert success">Tu perfil se actualizó correctamente.</div>
<?php endif; ?>

<?php if ($error): ?>
<div class="alert error"><?= esc($error) ?></div>
<?php endif; ?>

<form method="post">
<input type="hidden" name="csrf" value="<?= esc(csrf_token()) ?>">

<label>Ciudad
<input name="ciudad" maxlength="100" required
value="<?= esc($perfil['ciudad'] ?? '') ?>">
</label>

<label>Teléfono profesional
<input name="telefono" maxlength="20"
value="<?= esc($perfil['telefono_profesional'] ?? '') ?>">
</label>

<label>Años de experiencia
<input type="number" name="experiencia" min="0" max="80" required
value="<?= (int)$perfil['experiencia_anios'] ?>">
</label>

<label>Descripción profesional
<textarea name="descripcion" maxlength="2000"
placeholder="Describe tu experiencia y los servicios que ofreces"><?= esc($perfil['descripcion'] ?? '') ?></textarea>
</label>

<h2>Mis especialidades</h2>
<p class="muted">Selecciona las áreas jurídicas en las que trabajas.</p>

<?php foreach ($especialidades as $especialidad): ?>
<label class="check">
<input type="checkbox" name="especialidades[]"
value="<?= (int)$especialidad['id_especialidad'] ?>"
<?= in_array((int)$especialidad['id_especialidad'], $seleccionadas, true) ? 'checked' : '' ?>>
<?= esc($especialidad['nombre']) ?>
</label>
<?php endforeach; ?>

<button type="submit">Guardar cambios</button>
</form>
</section>
</main>
<footer class="lc-footer">LegalConecta · Plataforma de servicios jurídicos</footer>
</body>
</html>