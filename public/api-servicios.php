<?php
declare(strict_types=1);

require_once dirname(__DIR__).'/admin/app/bootstrap.php';
require_once dirname(__DIR__).'/shared/api.php';

api_ejecutar(function (): array {

    $id = api_id('id_abogado');

    $sql = "
        SELECT s.id_servicio, s.id_abogado,
               s.titulo, s.descripcion,
               s.precio_referencial,
               CONCAT(u.nombre,' ',u.apellido) AS abogado,
               a.ciudad
        FROM servicios s
        JOIN abogados a ON a.id_abogado=s.id_abogado
        JOIN usuarios u ON u.id_usuario=a.id_usuario
        WHERE s.estado='activo'
          AND a.estado_aprobacion='aprobado'
          AND u.estado='activo'
    ";

    $parametros = [];

    if ($id !== null) {
        $sql .= ' AND a.id_abogado=?';
        $parametros[] = $id;
    }

    $sql .= ' ORDER BY s.fecha_publicacion DESC, s.id_servicio DESC';

    $stmt = db()->prepare($sql);
    $stmt->execute($parametros);
    $servicios = $stmt->fetchAll();

    return [
        'total'=>count($servicios),
        'servicios'=>$servicios
    ];
});