<?php
require dirname(__DIR__) . '/app/bootstrap.php';
try {
    $admin = require_admin();
    $status = (string)($_GET['estado'] ?? 'todos');
    $valid = ['todos','pendiente','aprobado','rechazado'];
    if (!in_array($status, $valid, true)) $status = 'todos';
    $where = ($status === 'todos') ? '' : ' WHERE a.estado_aprobacion = ?';
    $stmt = db()->prepare('SELECT a.id_abogado, a.id_usuario, a.numero_matricula, a.descripcion, a.experiencia_anios, a.ciudad, a.estado_aprobacion, a.fecha_registro, u.nombre, u.apellido, u.correo, u.estado AS estado_usuario, (SELECT COUNT(*) FROM documentos_abogado d WHERE d.id_abogado=a.id_abogado) AS documentos FROM abogados a JOIN usuarios u ON u.id_usuario=a.id_usuario'.$where.' ORDER BY a.fecha_registro DESC, a.id_abogado DESC');
    $stmt->execute($status === 'todos' ? [] : [$status]);
    $items = $stmt->fetchAll();
    $counts = db()->query("SELECT estado_aprobacion, COUNT(*) AS total FROM abogados GROUP BY estado_aprobacion")->fetchAll();
    $totals = ['pendiente'=>0,'aprobado'=>0,'rechazado'=>0];
    foreach ($counts as $c) $totals[$c['estado_aprobacion']] = (int)$c['total'];
    $msg = get_flash();
    render_header('Panel de abogados', $admin);
} catch (Throwable $e) { error_log($e->getMessage()); http_response_code(500); exit('No se pudo cargar el panel. Revisa la configuración o los permisos de MySQL.'); }
?>
<h1>Gestión de abogados</h1><p class="muted">Revisa y administra los perfiles registrados en LegalConecta.</p>
<?php if ($msg): ?><p class="alert"><?=esc($msg)?></p><?php endif; ?>
<div class="stats"><article class="card"><small>Pendientes</small><strong><?= $totals['pendiente']?></strong></article><article class="card"><small>Aprobados</small><strong><?= $totals['aprobado']?></strong></article><article class="card"><small>Rechazados</small><strong><?= $totals['rechazado']?></strong></article></div>
<div class="filters"><span>Mostrar:</span><?php foreach (['todos'=>'Todos','pendiente'=>'Pendientes','aprobado'=>'Aprobados','rechazado'=>'Rechazados'] as $key=>$label): ?><a class="<?= $status===$key ? 'selected':'' ?>" href="?estado=<?=esc($key)?>"><?=esc($label)?></a><?php endforeach; ?> <a href="/historial.php">Ver historial</a></div>
<div class="table-scroll"><table><thead><tr><th>Abogado</th><th>Matrícula</th><th>Ciudad</th><th>Aprobación</th><th>Cuenta</th><th>Documentos</th><th>Acciones</th></tr></thead><tbody>
<?php foreach ($items as $a): ?>
<tr><td><strong><?=esc($a['nombre'].' '.$a['apellido'])?></strong><br><small><?=esc($a['correo'])?></small></td><td><?=esc($a['numero_matricula'])?></td><td><?=esc($a['ciudad'])?></td><td><span class="tag"><?=esc($a['estado_aprobacion'])?></span></td><td><?=esc($a['estado_usuario'])?></td><td><a href="/documentos.php?id=<?= (int)$a['id_abogado']?>">Ver (<?= (int)$a['documentos']?>)</a></td><td><div class="actions">
<?php foreach ([['aprobar','Aprobar'],['rechazar','Rechazar'],[$a['estado_usuario']==='activo'?'deshabilitar':'habilitar',$a['estado_usuario']==='activo'?'Deshabilitar':'Habilitar'],['eliminar','Eliminar']] as $act): ?>
<form method="post" action="/accion.php" onsubmit="return confirm(<?=esc(json_encode('¿Confirmar '.$act[1].' a '.$a['nombre'].' '.$a['apellido'].'?', JSON_HEX_APOS|JSON_HEX_QUOT))?>)"><input type="hidden" name="csrf" value="<?=esc(csrf_token())?>"><input type="hidden" name="id_abogado" value="<?= (int)$a['id_abogado']?>"><input type="hidden" name="accion" value="<?=esc($act[0])?>"><button type="submit" class="<?= $act[0]==='eliminar' ? 'danger':'' ?>"><?=esc($act[1])?></button></form>
<?php endforeach; ?></div></td></tr>
<?php endforeach; ?>
<?php if (!$items): ?><tr><td colspan="7">Todavía no hay abogados para mostrar.</td></tr><?php endif; ?>
</tbody></table></div><p class="muted note">Eliminar borra la cuenta y sus datos relacionados. La confirmación es obligatoria. Usa Deshabilitar si quieres conservar su información.</p>
<?php render_footer(); ?>
