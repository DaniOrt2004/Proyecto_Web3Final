<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/shared/auth.php';
init_session();

$error = '';
$rol = $_POST['rol'] ?? 'cliente';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $nombre = trim((string)($_POST['nombre'] ?? ''));
    $apellido = trim((string)($_POST['apellido'] ?? ''));
    $correo = strtolower(trim((string)($_POST['correo'] ?? '')));
    $clave = (string)($_POST['contrasena'] ?? '');
    $confirmacion = (string)($_POST['confirmacion'] ?? '');
    $rol = (string)($_POST['rol'] ?? '');
    $telefono = trim((string)($_POST['telefono'] ?? ''));
    $matricula = trim((string)($_POST['matricula'] ?? ''));
    $ciudad = trim((string)($_POST['ciudad'] ?? ''));

    if (!in_array($rol, ['cliente', 'abogado'], true)) {
        $error = 'Tipo de cuenta no válido.';
    } elseif ($nombre === '' || $apellido === '') {
        $error = 'Completa tu nombre y apellido.';
    } elseif (mb_strlen($nombre) > 100 || mb_strlen($apellido) > 100) {
        $error = 'El nombre o apellido es demasiado largo.';
    } elseif (!filter_var($correo, FILTER_VALIDATE_EMAIL) || strlen($correo) > 150) {
        $error = 'Ingresa un correo válido.';
    } elseif (strlen($clave) < 8) {
        $error = 'La contraseña debe tener al menos 8 caracteres.';
    } elseif ($clave !== $confirmacion) {
        $error = 'Las contraseñas no coinciden.';
    } elseif ($rol === 'abogado' && ($matricula === '' || $ciudad === '')) {
        $error = 'La matrícula y la ciudad son obligatorias para abogados.';
    } elseif (strlen($matricula) > 100 || strlen($ciudad) > 100 || strlen($telefono) > 20) {
        $error = 'Uno de los campos supera la longitud permitida.';
    } else {
        try {
            $pdo = db();
            $pdo->beginTransaction();

            $stmt = $pdo->prepare(
                'INSERT INTO usuarios
                (nombre, apellido, correo, contrasena, rol, estado)
                VALUES (?, ?, ?, ?, ?, ?)'
            );

            $stmt->execute([
                $nombre,
                $apellido,
                $correo,
                password_hash($clave, PASSWORD_DEFAULT),
                $rol,
                'activo'
            ]);

            $idUsuario = (int)$pdo->lastInsertId();

            if ($rol === 'cliente') {
                $stmt = $pdo->prepare(
                    'INSERT INTO clientes (id_usuario, telefono)
                     VALUES (?, ?)'
                );
                $stmt->execute([$idUsuario, $telefono ?: null]);
            } else {
                $stmt = $pdo->prepare(
                    'INSERT INTO abogados
                    (id_usuario, numero_matricula, ciudad, telefono_profesional, estado_aprobacion)
                    VALUES (?, ?, ?, ?, ?)'
                );
                $stmt->execute([
                    $idUsuario,
                    $matricula,
                    $ciudad,
                    $telefono ?: null,
                    'pendiente'
                ]);
            }

            $pdo->commit();

            header('Location: /login.php?registro=ok', true, 303);
            exit;
        } catch (PDOException $e) {
            if (isset($pdo) && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log($e->getMessage());

            $error = $e->getCode() === '23000'
                ? 'Este correo ya está registrado o existen datos duplicados.'
                : 'No se pudo completar el registro. Inténtalo nuevamente.';
        } catch (Throwable $e) {
            if (isset($pdo) && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log($e->getMessage());
            $error = 'No se pudo completar el registro.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Crear cuenta | LegalConecta</title>
<style>
*{box-sizing:border-box}
body{margin:0;background:#f3f5f9;color:#172b4d;font-family:Arial,sans-serif}
header{background:#172b4d;padding:22px 8%;color:white}
header a{color:white;text-decoration:none;font-size:23px;font-weight:bold}
main{max-width:570px;margin:45px auto;padding:0 18px}
.card{background:white;padding:35px;border-radius:16px;box-shadow:0 8px 32px #172b4d13}
h1{margin:0 0 10px;font-size:29px}
p{color:#657287;line-height:1.5}
label{display:block;font-weight:600;margin-top:17px;font-size:14px}
input,select{display:block;width:100%;padding:13px;margin-top:7px;border:1px solid #ccd4df;border-radius:8px;font-size:15px}
button{width:100%;padding:15px;margin-top:25px;background:#d5b77b;color:#172b4d;border:0;border-radius:8px;font-weight:bold;font-size:16px;cursor:pointer}
button:hover{background:#c5a568}
.alert{padding:12px;border-radius:8px;background:#fff1f1;color:#a52b2b}
.oculto{display:none}
.enlace{text-align:center;margin-top:22px}
.enlace a{color:#172b4d}
@media(max-width:600px){.card{padding:24px}}
</style>
<link rel="stylesheet" href="/assets/interfaz.css">
</head>
<body>
<?php render_menu_publico(usuario_actual()); ?>
<main>
<section class="card">
<h1>Crear una cuenta</h1>
<p>Regístrate para acceder a los servicios de LegalConecta.</p>

<?php if ($error !== ''): ?>
<div class="alert"><?= esc($error) ?></div>
<?php endif; ?>

<form method="post">
<input type="hidden" name="csrf" value="<?= esc(csrf_token()) ?>">

<label>Tipo de cuenta
<select name="rol" id="rol" required>
<option value="cliente" <?= $rol === 'cliente' ? 'selected' : '' ?>>Cliente</option>
<option value="abogado" <?= $rol === 'abogado' ? 'selected' : '' ?>>Abogado</option>
</select>
</label>

<label>Nombre
<input name="nombre" maxlength="100" required autocomplete="given-name"
value="<?= esc($_POST['nombre'] ?? '') ?>">
</label>

<label>Apellido
<input name="apellido" maxlength="100" required autocomplete="family-name"
value="<?= esc($_POST['apellido'] ?? '') ?>">
</label>

<label>Correo electrónico
<input name="correo" type="email" maxlength="150" required autocomplete="email"
value="<?= esc($_POST['correo'] ?? '') ?>">
</label>

<label>Teléfono
<input name="telefono" maxlength="20" autocomplete="tel"
value="<?= esc($_POST['telefono'] ?? '') ?>">
</label>

<div id="camposAbogado" class="oculto">
<label>Número de matrícula profesional
<input name="matricula" id="matricula" maxlength="100"
value="<?= esc($_POST['matricula'] ?? '') ?>">
</label>

<label>Ciudad
<input name="ciudad" id="ciudad" maxlength="100"
value="<?= esc($_POST['ciudad'] ?? '') ?>">
</label>
</div>

<label>Contraseña
<input name="contrasena" type="password" minlength="8" required autocomplete="new-password">
</label>

<label>Confirmar contraseña
<input name="confirmacion" type="password" minlength="8" required autocomplete="new-password">
</label>

<button type="submit">Crear cuenta</button>
</form>

<p class="enlace">¿Ya tienes una cuenta? <a href="/login.php">Iniciar sesión</a></p>
</section>
</main>
<script>
const rol = document.getElementById('rol');
const campos = document.getElementById('camposAbogado');
const matricula = document.getElementById('matricula');
const ciudad = document.getElementById('ciudad');

function actualizarCampos() {
    const esAbogado = rol.value === 'abogado';
    campos.classList.toggle('oculto', !esAbogado);
    matricula.required = esAbogado;
    ciudad.required = esAbogado;
}

rol.addEventListener('change', actualizarCampos);
actualizarCampos();
</script>
<footer class="lc-footer">LegalConecta · Plataforma de servicios jurídicos</footer>
</body>
</html>