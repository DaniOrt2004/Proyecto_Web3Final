<?php
require dirname(__DIR__) . '/app/bootstrap.php';
$admin = require_admin();
$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$id) { http_response_code(400); exit('ID no válido.'); }
$s = db()->prepare('SELECT u.nombre,u.apellido FROM abogados a JOIN usuarios u ON a.id_usuario=u.id_usuario WHERE a.id_abogado=?');
$s->execute([$id]); $lawyer=$s->fetch();
if (!$lawyer) {http_response_code(404);exit('Abogado no encontrado.');}
$s=db()->prepare('SELECT tipo_documento, nombre_archivo, estado_revision, fecha_subida FROM documentos_abogado WHERE id_abogado=? ORDER BY fecha_subida DESC');
$s->execute([$id]);$documents=$s->fetchAll();
render_header('Documentos del abogado', $admin);
?>
<h1>Documentos de <?=esc($lawyer['nombre'].' '.$lawyer['apellido'])?></h1><p><a href="/dashboard.php">Volver al panel</a></p><div class="card"><p class="muted">Se muestran los datos de los documentos. La descarga de archivos privados debe implementarse después con control de acceso; no exponemos rutas internas.</p>
<table><thead><tr><th>Tipo</th><th>Archivo</th><th>Revisión</th><th>Fecha</th></tr></thead><tbody>
<?php foreach($documents as $doc):?><tr><td><?=esc($doc['tipo_documento'])?></td><td><?=esc($doc['nombre_archivo'])?></td><td><?=esc($doc['estado_revision'])?></td><td><?=esc($doc['fecha_subida'])?></td></tr><?php endforeach;?>
<?php if(!$documents):?><tr><td colspan="4">No hay documentos registrados.</td></tr><?php endif;?></tbody></table></div>
<?php render_footer(); ?>
