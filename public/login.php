<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/shared/auth.php';

init_session();

$usuario = usuario_actual();

if ($usuario) {
    header(
        'Location: ' . (
            $usuario['rol'] === 'abogado'
            ? '/panel-abogado.php'
            : '/panel-cliente.php'
        )
    );
    exit;
}

$error = '';
$mensaje = isset($_GET['registro']) && $_GET['registro'] === 'ok'
    ? 'Tu cuenta fue creada correctamente. Ya puedes iniciar sesión.'
    : '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $intentos = $_SESSION['intentos_login'] ?? [];

    $intentos = array_values(array_filter(
        $intentos,
        fn($tiempo) => $tiempo > time() - 900
    ));

    if (count($intentos) >= 5) {
        $error = 'Demasiados intentos. Intenta nuevamente en 15 minutos.';
    } else {
        $correo = strtolower(trim((string)($_POST['correo'] ?? '')));
        $contrasena = (string)($_POST['contrasena'] ?? '');

        try {
            $stmt = db()->prepare(
                'SELECT id_usuario, nombre, apellido, correo,
                        contrasena, rol, estado
                 FROM usuarios
                 WHERE correo = ?
                 LIMIT 1'
            );

            $stmt->execute([$correo]);

            $cuenta = $stmt->fetch();

            if (
                $cuenta &&
                $cuenta['estado'] === 'activo' &&
                in_array($cuenta['rol'], ['cliente', 'abogado', 'administrador'], true) &&
                password_verify($contrasena, $cuenta['contrasena'])
            ) {
                if ($cuenta['rol'] === 'administrador') {
    $_SESSION['intentos_login'] = [];
    session_write_close();

    session_name('legalconecta_admin');
    session_id('');

    if (!session_start()) {
        throw new RuntimeException('Error de sesion administrativa.');
    }

    session_regenerate_id(true);
    $_SESSION = [];
    $_SESSION['admin_id'] = (int)$cuenta['id_usuario'];
    $_SESSION['login_attempts'] = [];

    session_write_close();

    header('Location: /admin/dashboard.php', true, 303);
    exit;
}

iniciar_sesion_usuario($cuenta);

                $_SESSION['intentos_login'] = [];

                $destino = $cuenta['rol'] === 'abogado'
                    ? '/panel-abogado.php'
                    : '/panel-cliente.php';

                header('Location: ' . $destino, true, 303);
                exit;
            }

            $intentos[] = time();
            $_SESSION['intentos_login'] = $intentos;

            $error = 'Correo o contraseña incorrectos, o cuenta inactiva.';
        } catch (Throwable $e) {
            error_log($e->getMessage());
            $error = 'No se pudo iniciar sesión. Inténtalo nuevamente.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Iniciar sesión | LegalConecta</title>
<style>
*{box-sizing:border-box}
body{margin:0;background:#f3f5f9;color:#172b4d;font-family:Arial,sans-serif}
header{background:#172b4d;padding:22px 8%}
header a{color:#fff;text-decoration:none;font-size:24px;font-weight:bold}
main{max-width:480px;margin:65px auto;padding:0 18px}
.card{background:white;padding:38px;border-radius:16px;box-shadow:0 8px 32px #172b4d13}
h1{font-size:29px;margin:0 0 10px}
p{color:#64748b;line-height:1.5}
label{display:block;margin-top:20px;font-weight:bold;font-size:14px}
input{display:block;width:100%;padding:14px;margin-top:8px;border:1px solid #cbd5e1;border-radius:8px;font-size:15px}
button{display:block;width:100%;padding:15px;margin-top:27px;background:#d5b77b;color:#172b4d;border:0;border-radius:8px;font-size:16px;font-weight:bold;cursor:pointer}
button:hover{background:#c7a45f}
.alert{padding:13px;border-radius:8px;margin-top:18px}
.error{background:#fff1f1;color:#a52b2b}
.success{background:#e8f7ed;color:#176b38}
.links{text-align:center;margin-top:25px}
.links a{color:#172b4d}
@media(max-width:600px){main{margin:35px auto}.card{padding:25px}}
</style>
<link rel="stylesheet" href="/assets/interfaz.css">
</head>
<body>
<?php render_menu_publico(usuario_actual()); ?>
<main>
<section class="card">
<h1>Iniciar sesión</h1>
<p>Accede a tu cuenta de cliente o abogado.</p>

<?php if ($mensaje): ?>
<div class="alert success"><?= esc($mensaje) ?></div>
<?php endif; ?>

<?php if ($error): ?>
<div class="alert error"><?= esc($error) ?></div>
<?php endif; ?>

<form method="post">
<input type="hidden" name="csrf" value="<?= esc(csrf_token()) ?>">

<label>Correo electrónico
<input type="email" name="correo" maxlength="150"
required autocomplete="username"
value="<?= esc($_POST['correo'] ?? '') ?>">
</label>

<label>Contraseña
<input type="password" name="contrasena"
required autocomplete="current-password">
</label>

<button type="submit">Ingresar</button>
</form>

<div class="links">
<p>¿No tienes una cuenta?
<a href="/registro.php">Regístrate aquí</a></p>
<p><a href="/">Volver al inicio</a></p>
</div>
</section>
</main>
<footer class="lc-footer">LegalConecta · Plataforma de servicios jurídicos</footer>
</body>
</html>