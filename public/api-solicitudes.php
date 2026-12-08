<?php
declare(strict_types=1);

require_once dirname(__DIR__).'/shared/auth.php';
require_once dirname(__DIR__).'/shared/api.php';

api_ejecutar(function (): array {

    $usuario = api_usuario();

    $sql = "
        SELECT sol.id_solicitud,
               sol.estado,
               sol.fecha_solicitud,
               s.titulo AS servicio,
               CONCAT(uc.nombre,' ',uc.apellido) AS cliente,
               CONCAT(ua.nombre,' ',ua.apellido) AS abogado
        FROM solicitudes sol
        JOIN clientes c ON c.id_cliente=sol.id_cliente
        JOIN usuarios uc ON uc.id_usuario=c.id_usuario
        JOIN servicios s ON s.id_servicio=sol.id_servicio
        JOIN abogados a ON a.id_abogado=s.id_abogado
        JOIN usuarios ua ON ua.id_usuario=a.id_usuario
    ";

    if ($usuario['rol']==='cliente') {
        $sql .= ' WHERE c.id_usuario=?';
    } else {
        $sql .= ' WHERE a.id_usuario=?';
    }

    $sql .= ' ORDER BY sol.fecha_solicitud DESC,sol.id_solicitud DESC';

    $stmt = db()->prepare($sql);
    $stmt->execute([(int)$usuario['id_usuario']]);

    $solicitudes = $stmt->fetchAll();

    return [
        'rol'=>$usuario['rol'],
        'total'=>count($solicitudes),
        'solicitudes'=>$solicitudes
    ];
});