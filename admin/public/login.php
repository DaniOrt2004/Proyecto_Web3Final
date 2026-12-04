<?php
require dirname(__DIR__) . '/app/bootstrap.php';
init_session();
if (current_admin()) go('/dashboard.php');
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $attempts = $_SESSION['login_attempts'] ?? [];
    $attempts = array_values(array_filter($attempts, fn($time) => $time > time() - 900));
    if (count($attempts) >= 5) {
        $error = 'Demasiados intentos. Intenta nuevamente en 15 minutos.';
    } else {
        $email = trim((string)($_POST['correo'] ?? ''));
        $pass = (string)($_POST['contrasena'] ?? '');
        try {
            $s = db()->prepare('SELECT id_usuario, contrasena FROM usuarios WHERE correo=? AND rol=? AND estado=? LIMIT 1');
            $s->execute([$email,'administrador','activo']);
            $u = $s->fetch();
            if ($u && password_verify($pass, $u['contrasena'])) {
                session_regenerate_id(true);
                $_SESSION['admin_id'] = (int)$u['id_usuario'];
                $_SESSION['login_attempts'] = [];
                go('/dashboard.php');
            }
            $attempts[] = time(); $_SESSION['login_attempts'] = $attempts;
            $error = 'Correo o contraseña incorrectos.';
        } catch (Throwable $e) { error_log($e->getMessage()); $error = 'No fue posible conectar con la base de datos. Revisa la configuración.'; }
    }
}
render_header('Iniciar sesión');
?>
<section class="login card"><h1>Ingreso del administrador</h1><p class="muted">Solo para cuentas con rol administrador.</p>
<?php if ($error): ?><p class="alert error"><?=esc($error)?></p><?php endif; ?>
<form method="post"><input type="hidden" name="csrf" value="<?=esc(csrf_token())?>">
<label>Correo electrónico<input type="email" name="correo" required autocomplete="username"></label>
<label>Contraseña<input type="password" name="contrasena" required autocomplete="current-password"></label>
<button class="primary" type="submit">Ingresar</button></form></section>
<?php render_footer(); ?>
