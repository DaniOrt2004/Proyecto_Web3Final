<?php
declare(strict_types=1);

$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$path = rawurldecode($path ?: '/');

if ($path === '/admin') {
    header('Location: /admin/');
    exit;
}

$isAdmin = strpos($path, '/admin/') === 0;

$root = $isAdmin
    ? __DIR__ . '/admin/public'
    : __DIR__ . '/public';

$relative = $isAdmin ? substr($path, 7) : ltrim($path, '/');

if ($relative === '') {
    $relative = $isAdmin ? 'index.php' : 'index.html';
}

$file = realpath($root . '/' . $relative);
$base = realpath($root);

if (!$file || !$base || !is_file($file) ||
    strpos($file, $base . DIRECTORY_SEPARATOR) !== 0) {
    http_response_code(404);
    exit('Pagina no encontrada.');
}

$extension = strtolower(pathinfo($file, PATHINFO_EXTENSION));

if ($extension === 'php') {
    $_SERVER['SCRIPT_FILENAME'] = $file;
    chdir(dirname($file));
    require $file;
    exit;
}

$types = [
    'html' => 'text/html; charset=UTF-8',
    'css' => 'text/css; charset=UTF-8',
    'js' => 'application/javascript',
    'png' => 'image/png',
    'jpg' => 'image/jpeg',
    'jpeg' => 'image/jpeg',
    'svg' => 'image/svg+xml',
    'webp' => 'image/webp',
    'ico' => 'image/x-icon',
];

if (!isset($types[$extension])) {
    http_response_code(403);
    exit('Acceso restringido.');
}

header('Content-Type: ' . $types[$extension]);
readfile($file);