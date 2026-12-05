<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/admin/app/bootstrap.php';

function usuario_actual(): ?array
{
    init_session();

    if (empty($_SESSION['usuario_id'])) {
        return null;
    }

    $stmt = db()->prepare(
        "SELECT id_usuario, nombre, apellido, correo, rol, estado
         FROM usuarios
         WHERE id_usuario = ?
         LIMIT 1"
    );

    $stmt->execute([$_SESSION['usuario_id']]);
    $usuario = $stmt->fetch();

    if (!$usuario || $usuario['estado'] !== 'activo') {
        unset($_SESSION['usuario_id']);
        return null;
    }

    return $usuario;
}

function exigir_usuario(?string $rol = null): array
{
    $usuario = usuario_actual();

    if (!$usuario) {
        header('Location: /login.php');
        exit;
    }

    if ($rol !== null && $usuario['rol'] !== $rol) {
        http_response_code(403);
        exit('No tienes permiso para acceder a esta pagina.');
    }

    return $usuario;
}

function iniciar_sesion_usuario(array $usuario): void
{
    init_session();
    session_regenerate_id(true);

    unset($_SESSION['admin_id']);
    $_SESSION['usuario_id'] = (int)$usuario['id_usuario'];
}

function cerrar_sesion_usuario(): void
{
    init_session();
    $_SESSION = [];

    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();

        setcookie(session_name(), '', [
            'expires' => time() - 3600,
            'path' => $params['path'],
            'domain' => $params['domain'],
            'secure' => $params['secure'],
            'httponly' => $params['httponly'],
            'samesite' => $params['samesite'] ?? 'Lax'
        ]);
    }

    session_destroy();
}
