<?php
declare(strict_types=1);

require_once dirname(__DIR__).'/shared/auth.php';
require_once dirname(__DIR__).'/shared/api.php';

api_ejecutar(function (): array {

    $usuario = api_usuario();
    $id = (int)$usuario['id_usuario'];
    $avisos = [];

    if ($usuario['rol']==='abogado') {

        $stmt = db()->prepare("
            SELECT estado_aprobacion
            FROM abogados
            WHERE id_usuario=?
        ");

        $stmt->execute([$id]);
        $perfil = $stmt->fetch();

        if ($perfil) {
            $mensajes = [
                'pendiente'=>'Tu perfil esta pendiente de revision.',
                'aprobado'=>'Tu perfil profesional fue aprobado.',
                'rechazado'=>'Tu perfil profesional fue rechazado.'
            ];

            $avisos[] = [
                'tipo'=>'perfil',
                'mensaje'=>$mensajes[$perfil['estado_aprobacion']],
                'url'=>'/panel-abogado.php'
            ];
        }

        $stmt = db()->prepare("
            SELECT COUNT(*)
            FROM solicitudes sol
            JOIN servicios s ON s.id_servicio=sol.id_servicio
            JOIN abogados a ON a.id_abogado=s.id_abogado
            WHERE a.id_usuario=?
              AND sol.estado='pendiente'
        ");

        $stmt->execute([$id]);
        $cantidad = (int)$stmt->fetchColumn();

        if ($cantidad > 0) {
            $avisos[] = [
                'tipo'=>'solicitudes',
                'mensaje'=>'Tienes '.$cantidad.' solicitudes pendientes.',
                'url'=>'/solicitudes-abogado.php'
            ];
        }

    } else {

        $stmt = db()->prepare("
            SELECT sol.estado, COUNT(*) AS total
            FROM solicitudes sol
            JOIN clientes c ON c.id_cliente=sol.id_cliente
            WHERE c.id_usuario=?
            GROUP BY sol.estado
        ");

        $stmt->execute([$id]);

        foreach ($stmt->fetchAll() as $fila) {
            $avisos[] = [
                'tipo'=>'solicitudes',
                'mensaje'=>'Solicitudes en estado '.$fila['estado'].': '.$fila['total'],
                'url'=>'/mis-solicitudes.php'
            ];
        }
    }

    return [
        'total'=>count($avisos),
        'notificaciones'=>$avisos
    ];
});