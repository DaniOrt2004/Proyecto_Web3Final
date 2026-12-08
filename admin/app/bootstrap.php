<?php
declare(strict_types=1);

function settings(): array {
    $path = dirname(__DIR__) . '/config.local.php';

    if (getenv('DB_HOST') !== false) {
        $cfg = [
            'host' => getenv('DB_HOST'),
            'port' => (int)(getenv('DB_PORT') ?: 3306),
            'database' => getenv('DB_NAME'),
            'username' => getenv('DB_USER'),
            'password' => getenv('DB_PASSWORD'),
            'ssl_ca' => getenv('DB_SSL_CA'),
        ];

        foreach (['host', 'database', 'username', 'password', 'ssl_ca'] as $key) {
            if ($cfg[$key] === false || $cfg[$key] === '') {
                throw new RuntimeException('Configuracion de base de datos incompleta.');
            }
        }

        return $cfg;
    }

    if (!is_readable($path)) {
        throw new RuntimeException('Falta la configuracion local.');
    }

    return require $path;
}

function db(): PDO {
    static $pdo = null;
    if ($pdo !== null) return $pdo;
    $cfg = settings();
    if (!is_readable($cfg['ssl_ca'])) throw new RuntimeException('No se encuentra el certificado CA de Aiven. Revisa ssl_ca en config.local.php.');
    $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $cfg['host'], $cfg['port'], $cfg['database']);
    $opts = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
        PDO::MYSQL_ATTR_SSL_CA => $cfg['ssl_ca'],
        PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT => true,
    ];
    $pdo = new PDO($dsn, $cfg['username'], $cfg['password'], $opts);
    return $pdo;
}
function init_session(): void {
    if (PHP_SAPI === 'cli') return;
    if (session_status() === PHP_SESSION_ACTIVE) return;

    $https = getenv('LC_FORCE_HTTPS') === '1'
        || (!empty($_SERVER['HTTPS'])
        && $_SERVER['HTTPS'] !== 'off');

    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.use_trans_sid', '0');

    session_name(
        defined('LC_PUBLIC') && LC_PUBLIC
            ? 'legalconecta_public'
            : 'legalconecta_admin'
    );

    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'httponly' => true,
        'secure' => $https,
        'samesite' => 'Lax'
    ]);

    session_start();
}
function esc(?string $value): string { return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function go(string $url): void { header('Location: ' . $url); exit; }
function csrf_token(): string {
    init_session();
    if (!isset($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf'];
}
function verify_csrf(): void {
    init_session();
    if (!hash_equals(csrf_token(), (string)($_POST['csrf'] ?? ''))) {
        http_response_code(403); exit('Solicitud inválida (CSRF).');
    }
}
function current_admin(): ?array {
    init_session();
    if (!isset($_SESSION['admin_id'])) return null;
    $s = db()->prepare('SELECT id_usuario, nombre, apellido, correo FROM usuarios WHERE id_usuario=? AND rol=? AND estado=? LIMIT 1');
    $s->execute([$_SESSION['admin_id'], 'administrador', 'activo']);
    $data = $s->fetch();
    return $data ?: null;
}
function require_admin(): array {
    $admin = current_admin();
    if (!$admin) { unset($_SESSION['admin_id']); go('login.php'); }
    return $admin;
}
function flash(string $message): void { init_session(); $_SESSION['flash'] = $message; }
function get_flash(): string { init_session(); $m = $_SESSION['flash'] ?? ''; unset($_SESSION['flash']); return $m; }
function render_header(string $title, ?array $admin = null): void {
    $name = $admin ? esc($admin['nombre']) : '';
    $nav = $admin ? '<nav><a href="dashboard.php">Panel</a><a href="historial.php">Historial</a><span>Sesión: '.$name.'</span><form method="post" action="logout.php"><input type="hidden" name="csrf" value="'.esc(csrf_token()).'"><button type="submit">Salir</button></form></nav>' : '';
    echo '<!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>'.esc($title).' | LegalConecta</title><link rel="stylesheet" href="assets/style.css"></head><body><header class="top"><div class="wrap top-inner"><strong>LegalConecta <small>Administración</small></strong>'.$nav.'</div></header><main class="wrap">';
}
function render_footer(): void { echo '</main><footer class="wrap muted foot">LegalConecta — módulo de administrador</footer></body></html>'; }
