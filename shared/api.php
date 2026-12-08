<?php
declare(strict_types=1);

function api_responder(array $datos, int $estado = 200): void
{
    http_response_code($estado);
    echo json_encode(
        $datos,
        JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE
    );
    exit;
}

function api_ejecutar(callable $accion): void
{
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');

    if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
        header('Allow: GET');
        api_responder(['error'=>'Metodo no permitido'],405);
    }

    try {
        api_responder($accion());
    } catch (Throwable $e) {
        error_log($e->getMessage());
        api_responder(['error'=>'No se pudo procesar la consulta'],503);
    }
}

function api_usuario(): array
{
    $usuario = usuario_actual();

    if (!$usuario) {
        api_responder(['error'=>'Autenticacion requerida'],401);
    }

    if (!in_array($usuario['rol'],['cliente','abogado'],true)) {
        api_responder(['error'=>'Acceso restringido'],403);
    }

    return $usuario;
}

function api_id(string $campo, bool $obligatorio = false): ?int
{
    if (!isset($_GET[$campo]) && !$obligatorio) {
        return null;
    }

    $id = filter_input(
        INPUT_GET,
        $campo,
        FILTER_VALIDATE_INT,
        ['options'=>['min_range'=>1]]
    );

    if (!$id) {
        api_responder(['error'=>'Identificador no valido'],400);
    }

    return $id;
}