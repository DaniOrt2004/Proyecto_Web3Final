<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/admin/app/bootstrap.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    header('Allow: GET');
    echo json_encode(['error' => 'Metodo no permitido']);
    exit;
}

try {
    $sql = "
        SELECT
            a.id_abogado,
            CONCAT(u.nombre, ' ', u.apellido) AS nombre,
            CASE
                WHEN u.correo LIKE 'demo-v1-%@legalconecta.test'
                THEN 1 ELSE 0
            END AS es_demo,
            a.ciudad,
            a.descripcion,
            a.experiencia_anios AS experiencia,
            COALESCE(e.especialidades, '') AS especialidades,
            r.calificacion,
            COALESCE(r.total_resenas, 0) AS total_resenas
        FROM abogados a
        INNER JOIN usuarios u
            ON u.id_usuario = a.id_usuario
        LEFT JOIN (
            SELECT
                ae.id_abogado,
                GROUP_CONCAT(
                    DISTINCT es.nombre
                    ORDER BY es.nombre
                    SEPARATOR ', '
                ) AS especialidades
            FROM abogado_especialidad ae
            INNER JOIN especialidades es
                ON es.id_especialidad = ae.id_especialidad
            WHERE es.estado = 'activo'
            GROUP BY ae.id_abogado
        ) e ON e.id_abogado = a.id_abogado
        LEFT JOIN (
            SELECT
                s.id_abogado,
                ROUND(AVG(re.calificacion), 1) AS calificacion,
                COUNT(re.id_resena) AS total_resenas
            FROM resenas re
            INNER JOIN solicitudes sol
                ON sol.id_solicitud = re.id_solicitud
            INNER JOIN servicios s
                ON s.id_servicio = sol.id_servicio
            GROUP BY s.id_abogado
        ) r ON r.id_abogado = a.id_abogado
        WHERE a.estado_aprobacion = 'aprobado'
          AND u.estado = 'activo'
        ORDER BY u.nombre, u.apellido
    ";

    $abogados = db()->query($sql)->fetchAll();

    foreach ($abogados as &$abogado) {
        $abogado['es_demo'] = (bool)$abogado['es_demo'];
        $abogado['id_abogado'] = (int)$abogado['id_abogado'];
        $abogado['experiencia'] = (int)$abogado['experiencia'];
        $abogado['total_resenas'] = (int)$abogado['total_resenas'];
        $abogado['calificacion'] = $abogado['calificacion'] !== null
            ? (float)$abogado['calificacion']
            : null;
    }
    unset($abogado);

    echo json_encode(
        ['abogados' => $abogados],
        JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE
    );
} catch (Throwable $e) {
    error_log($e->getMessage());
    http_response_code(503);
    echo json_encode(
        ['error' => 'No se pudo consultar el listado de abogados.']
    );
}