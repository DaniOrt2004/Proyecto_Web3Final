<?php
declare(strict_types=1);

define('LC_PUBLIC', true);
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
        render_acceso_denegado($usuario);
        exit;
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

function render_acceso_denegado(array $usuario): void {
    echo '<!doctype html><html lang="es"><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Acceso restringido | LegalConecta</title><link rel="stylesheet" href="/assets/interfaz.css"><body>';
    render_menu_publico($usuario);
    echo '<main><section class="card"><h1>Acceso restringido</h1><p>Esta función no está disponible para tu tipo de cuenta.</p><a class="lc-action" href="'.($usuario['rol']==='abogado'?'/panel-abogado.php':'/panel-cliente.php').'">Volver a mi panel</a></section></main></body></html>';
}
function render_menu_publico(?array $cuenta): void {
    $links = ['/index.html'=>'Inicio','/index.html#abogados'=>'Buscar abogados'];
    if (!$cuenta) $links += ['/login.php'=>'Iniciar sesión','/registro.php'=>'Crear cuenta'];
    elseif ($cuenta['rol']==='cliente') $links += ['/panel-cliente.php'=>'Mi panel','/mis-solicitudes.php'=>'Mis solicitudes'];
    elseif ($cuenta['rol']==='abogado') $links += ['/panel-abogado.php'=>'Mi panel','/editar-perfil.php'=>'Mi perfil','/servicios-abogado.php'=>'Mis servicios','/solicitudes-abogado.php'=>'Solicitudes','/resenas-abogado.php'=>'Reseñas'];
    echo '<header class="lc-top"><a class="lc-brand" href="/index.html"><span class="lc-mark">§</span> Legal<span>Conecta</span></a><nav class="lc-menu">';
    foreach ($links as $url=>$label) echo '<a href="'.esc($url).'">'.esc($label).'</a>';
    if ($cuenta) echo '<form method="post" action="/logout.php"><input type="hidden" name="csrf" value="'.esc(csrf_token()).'"><button type="submit">Cerrar sesión</button></form>';
    echo '</nav></header>';
}
