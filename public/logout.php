<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/shared/auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    exit('Método no permitido.');
}

verify_csrf();
cerrar_sesion_usuario();

header('Location: /login.php', true, 303);
exit;