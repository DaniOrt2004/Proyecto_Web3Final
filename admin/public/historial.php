<?php
require dirname(__DIR__) . '/app/bootstrap.php';
$admin=require_admin();
$items=db()->query('SELECT aa.id_accion,aa.id_abogado,aa.tipo_accion,aa.descripcion,aa.fecha_accion,u.nombre,u.apellido FROM acciones_admin aa JOIN usuarios u ON u.id_usuario=aa.id_administrador ORDER BY aa.fecha_accion DESC, aa.id_accion DESC LIMIT 200')->fetchAll();
render_header('Historial de administración',$admin);
?>
<h1>Historial de administración</h1><p><a href="/dashboard.php">Volver al panel</a></p><div class="table-scroll"><table><thead><tr><th>Fecha</th><th>Administrador</th><th>Acción</th><th>Detalle</th></tr></thead><tbody>
<?php foreach($items as $i):?><tr><td><?=esc($i['fecha_accion'])?></td><td><?=esc($i['nombre'].' '.$i['apellido'])?></td><td><?=esc($i['tipo_accion'])?></td><td><?=esc($i['descripcion'])?></td></tr><?php endforeach;?>
<?php if (!$items):?><tr><td colspan="4">Aún no hay acciones registradas.</td></tr><?php endif;?></tbody></table></div>
<?php render_footer(); ?>
