<?php
require dirname(__DIR__) . '/app/bootstrap.php';
init_session();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); exit('Método no permitido'); }
$admin = require_admin();
verify_csrf();
$id = filter_var($_POST['id_abogado'] ?? null, FILTER_VALIDATE_INT);
$action = (string)($_POST['accion'] ?? '');
$allowed = ['aprobar','rechazar','habilitar','deshabilitar','eliminar'];
if (!$id || !in_array($action, $allowed, true)) { http_response_code(400); exit('Solicitud inválida.'); }
try {
    $conn = db(); $conn->beginTransaction();
    $find = $conn->prepare('SELECT a.id_abogado, a.id_usuario, a.estado_aprobacion, u.estado FROM abogados a JOIN usuarios u ON u.id_usuario=a.id_usuario WHERE a.id_abogado=? FOR UPDATE');
    $find->execute([$id]); $lawyer = $find->fetch();
    if (!$lawyer) throw new RuntimeException('El abogado no existe.');
    if ($action === 'aprobar' || $action === 'rechazar') {
        $state = $action === 'aprobar' ? 'aprobado' : 'rechazado';
        $s = $conn->prepare('UPDATE abogados SET estado_aprobacion=?, fecha_aprobacion=? WHERE id_abogado=?');
        $s->execute([$state, $state==='aprobado' ? date('Y-m-d H:i:s') : null, $id]);
    } elseif ($action === 'habilitar' || $action === 'deshabilitar') {
        $s = $conn->prepare('UPDATE usuarios SET estado=? WHERE id_usuario=?');
        $s->execute([$action === 'habilitar' ? 'activo' : 'inactivo', $lawyer['id_usuario']]);
    } else {
        // La tabla acciones_admin usa ON DELETE SET NULL; preservamos el ID en descripción.
        $s = $conn->prepare('DELETE FROM usuarios WHERE id_usuario=? AND rol=?');
        $s->execute([$lawyer['id_usuario'], 'abogado']);
        if ($s->rowCount() !== 1) throw new RuntimeException('No se pudo eliminar la cuenta.');
    }
    $log = $conn->prepare('INSERT INTO acciones_admin (id_administrador, id_abogado, tipo_accion, descripcion) VALUES (?,?,?,?)');
    $log->execute([$admin['id_usuario'], $action==='eliminar' ? null : $id, $action, 'Acción '.$action.' sobre abogado ID '.$id.' (usuario ID '.$lawyer['id_usuario'].')']);
    $conn->commit();
    flash('Operación realizada: '.$action.'.');
} catch (Throwable $e) {
    if (isset($conn) && $conn->inTransaction()) $conn->rollBack();
    error_log($e->getMessage()); flash('No se pudo realizar la operación. Revisa si el registro existe y los permisos.');
}
go('/dashboard.php');
