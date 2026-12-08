<?php
declare(strict_types=1);

require_once dirname(__DIR__).'/admin/app/bootstrap.php';
require_once dirname(__DIR__).'/shared/api.php';

api_ejecutar(function (): array {

    $id = api_id('id_abogado',true);

    $stmt = db()->prepare("
        SELECT a.id_abogado
        FROM abogados a
        JOIN usuarios u ON u.id_usuario=a.id_usuario
        WHERE a.id_abogado=?
          AND a.estado_aprobacion='aprobado'
          AND u.estado='activo'
    ");

    $stmt->execute([$id]);

    if (!$stmt->fetch()) {
        api_responder(['error'=>'Abogado no disponible'],404);
    }

    $stmt = db()->prepare("
        SELECT r.calificacion, r.comentario,
               r.fecha_resena, s.titulo AS servicio
        FROM resenas r
        JOIN solicitudes sol
            ON sol.id_solicitud=r.id_solicitud
        JOIN servicios s
            ON s.id_servicio=sol.id_servicio
        WHERE s.id_abogado=?
        ORDER BY r.fecha_resena DESC,r.id_resena DESC
    ");

    $stmt->execute([$id]);
    $resenas = $stmt->fetchAll();
    $total = count($resenas);

    return [
        'id_abogado'=>$id,
        'total'=>$total,
        'promedio'=>$total
            ? round(array_sum(array_column($resenas,'calificacion'))/$total,1)
            : null,
        'resenas'=>$resenas
    ];
});