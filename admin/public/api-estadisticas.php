<?php
declare(strict_types=1);

require_once dirname(__DIR__).'/app/bootstrap.php';
require_once dirname(__DIR__,2).'/shared/api.php';

api_ejecutar(function (): array {

    if (!current_admin()) {
        api_responder(['error'=>'Acceso administrativo requerido'],401);
    }

    $metricas = db()->query("
        SELECT
            (SELECT COUNT(*) FROM usuarios) AS usuarios,
            (SELECT COUNT(*) FROM clientes) AS clientes,
            (SELECT COUNT(*) FROM abogados) AS abogados,
            (SELECT COUNT(*) FROM servicios) AS servicios,
            (SELECT COUNT(*) FROM solicitudes) AS solicitudes,
            (SELECT COUNT(*) FROM resenas) AS resenas
    ")->fetch();

    $abogados = db()->query("
        SELECT estado_aprobacion AS estado,
               COUNT(*) AS total
        FROM abogados
        GROUP BY estado_aprobacion
    ")->fetchAll();

    $solicitudes = db()->query("
        SELECT estado, COUNT(*) AS total
        FROM solicitudes
        GROUP BY estado
    ")->fetchAll();

    return [
        'metricas'=>array_map('intval',$metricas),
        'abogados_por_estado'=>$abogados,
        'solicitudes_por_estado'=>$solicitudes
    ];
});