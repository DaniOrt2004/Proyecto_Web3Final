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
    $metricas = db()->query("
        SELECT
            (SELECT COUNT(*) FROM usuarios) AS usuarios,
            (SELECT COUNT(*) FROM clientes) AS clientes,
            (SELECT COUNT(*) FROM abogados) AS abogados,
            (SELECT COUNT(*) FROM servicios) AS servicios,
            (SELECT COUNT(*) FROM solicitudes) AS solicitudes,
            (SELECT COUNT(*) FROM resenas) AS resenas
    ")->fetch();

    $estadosSolicitudes = [
        'pendiente'=>0,
        'aceptada'=>0,
        'rechazada'=>0,
        'finalizada'=>0
    ];

    $filasSolicitudes = db()->query("
        SELECT estado, COUNT(*) AS total
        FROM solicitudes
        GROUP BY estado
    ")->fetchAll();

    foreach ($filasSolicitudes as $fila) {
        $estadosSolicitudes[$fila['estado']] = (int)$fila['total'];
    }

    $estadisticasEspecialidades = db()->query("
        SELECT e.nombre, COUNT(DISTINCT u.id_usuario) AS total
        FROM especialidades e
        LEFT JOIN abogado_especialidad ae
            ON ae.id_especialidad = e.id_especialidad
        LEFT JOIN abogados a
            ON a.id_abogado = ae.id_abogado
            AND a.estado_aprobacion = 'aprobado'
        LEFT JOIN usuarios u
            ON u.id_usuario = a.id_usuario
            AND u.estado = 'activo'
        WHERE e.estado = 'activo'
        GROUP BY e.id_especialidad, e.nombre
        ORDER BY total DESC, e.nombre
    ")->fetchAll();

    $msg = get_flash();
    render_header('Panel de abogados', $admin);
} catch (Throwable $e) { error_log($e->getMessage()); http_response_code(500); exit('No se pudo cargar el panel. Revisa la configuración o los permisos de MySQL.'); }
?>
<h1>Gestión de abogados</h1><p class="muted">Revisa y administra los perfiles registrados en LegalConecta.</p>
<?php if ($msg): ?><p class="alert"><?=esc($msg)?></p><?php endif; ?>
<style>
.lc-dashboard {
    margin: 24px 0 32px;
}
.lc-kpis {
    display: grid;
    grid-template-columns: repeat(3,minmax(0,1fr));
    gap: 16px;
    margin-bottom: 24px;
}
.lc-kpi {
    background: white;
    border: 1px solid #e4eaf0;
    border-top: 3px solid #c9a66b;
    border-radius: 12px;
    padding: 22px;
    box-shadow: 0 5px 18px rgba(20,38,64,.05);
}
.lc-kpi small {
    display: block;
    color: #687b8e;
    font-size: 13px;
    margin-bottom: 12px;
}
.lc-kpi strong {
    display: block;
    font-size: 34px;
    color: #142640;
}
.lc-charts {
    display: grid;
    grid-template-columns: repeat(2,minmax(0,1fr));
    gap: 18px;
}
.lc-chart {
    background: white;
    border: 1px solid #e4eaf0;
    border-radius: 14px;
    padding: 24px;
}
.lc-chart h3 {
    color: #142640;
    margin: 0 0 22px;
    font-size: 17px;
}
.lc-chart-wide {
    grid-column: 1 / -1;
}
.lc-bar-row {
    margin-bottom: 18px;
}
.lc-bar-label {
    display: flex;
    justify-content: space-between;
    gap: 12px;
    font-size: 13px;
    margin-bottom: 8px;
}
.lc-bar-track {
    height: 12px;
    background: #edf1f5;
    border-radius: 6px;
    overflow: hidden;
}
.lc-bar-fill {
    height: 100%;
    border-radius: 6px;
}
.lc-section-heading {
    color: #142640;
    margin: 35px 0 12px;
}
@media(max-width:800px) {
    .lc-kpis {
        grid-template-columns: repeat(2,minmax(0,1fr));
    }
    .lc-charts {
        grid-template-columns: 1fr;
    }
}
@media(max-width:480px) {
    .lc-kpi {
        padding: 16px;
    }
    .lc-kpi strong {
        font-size: 27px;
    }
    .lc-chart {
        padding: 18px;
    }
}
</style>

<section class="lc-dashboard">

<h2>Resumen general de LegalConecta</h2>
<p class="muted">Indicadores actualizados desde la base de datos.</p>

<div class="lc-kpis">
<?php foreach ([
    'usuarios'=>'Usuarios registrados',
    'clientes'=>'Clientes registrados',
    'abogados'=>'Abogados registrados',
    'servicios'=>'Servicios registrados',
    'solicitudes'=>'Solicitudes recibidas',
    'resenas'=>'Reseñas registradas'
] as $clave=>$etiqueta): ?>
    <article class="lc-kpi">
        <small><?= esc($etiqueta) ?></small>
        <strong><?= (int)$metricas[$clave] ?></strong>
    </article>
<?php endforeach; ?>
</div>

<div class="lc-charts">

<article class="lc-chart">
    <h3>Estado de aprobación de abogados</h3>

    <?php
    $totalAbogados = array_sum($totals);
    $coloresAbogados = [
        'aprobado'=>'#398467',
        'pendiente'=>'#c9a66b',
        'rechazado'=>'#c15b5b'
    ];
    ?>

    <?php foreach ($coloresAbogados as $estado=>$color): ?>
        <?php
        $cantidad = $totals[$estado];
        $porcentaje = $totalAbogados
            ? round($cantidad / $totalAbogados * 100, 1)
            : 0;
        ?>
        <div class="lc-bar-row">
            <div class="lc-bar-label">
                <span><?= esc(ucfirst($estado)) ?></span>
                <strong><?= $cantidad ?> (<?= $porcentaje ?>%)</strong>
            </div>
            <div class="lc-bar-track">
                <div class="lc-bar-fill"
                     style="width:<?= $porcentaje ?>%;background:<?= esc($color) ?>">
                </div>
            </div>
        </div>
    <?php endforeach; ?>
</article>

<article class="lc-chart">
    <h3>Solicitudes por estado</h3>

    <?php
    $totalSolicitudes = array_sum($estadosSolicitudes);
    $coloresSolicitudes = [
        'pendiente'=>'#c9a66b',
        'aceptada'=>'#398467',
        'rechazada'=>'#c15b5b',
        'finalizada'=>'#203a59'
    ];
    ?>

    <?php foreach ($estadosSolicitudes as $estado=>$cantidad): ?>
        <?php
        $porcentaje = $totalSolicitudes
            ? round($cantidad / $totalSolicitudes * 100, 1)
            : 0;
        ?>
        <div class="lc-bar-row">
            <div class="lc-bar-label">
                <span><?= esc(ucfirst($estado)) ?></span>
                <strong><?= $cantidad ?> (<?= $porcentaje ?>%)</strong>
            </div>
            <div class="lc-bar-track">
                <div class="lc-bar-fill"
                     style="width:<?= $porcentaje ?>%;background:<?= esc($coloresSolicitudes[$estado]) ?>">
                </div>
            </div>
        </div>
    <?php endforeach; ?>
</article>

<article class="lc-chart lc-chart-wide">
    <h3>Abogados disponibles por especialidad jurídica</h3>

    <?php
    $maxEspecialidad = max(
        1,
        ...array_map('intval',array_column($estadisticasEspecialidades,'total'))
    );
    ?>

    <?php foreach ($estadisticasEspecialidades as $especialidad): ?>
        <?php
        $cantidad = (int)$especialidad['total'];
        $ancho = round($cantidad / $maxEspecialidad * 100, 1);
        ?>
        <div class="lc-bar-row">
            <div class="lc-bar-label">
                <span><?= esc($especialidad['nombre']) ?></span>
                <strong><?= $cantidad ?></strong>
            </div>
            <div class="lc-bar-track">
                <div class="lc-bar-fill"
                     style="width:<?= $ancho ?>%;background:#203a59">
                </div>
            </div>
        </div>
    <?php endforeach; ?>

    <p class="muted">Un abogado puede pertenecer a varias especialidades.</p>
</article>

</div>
</section>

<h2 class="lc-section-heading">Administración de abogados</h2>

<div class="stats"><article class="card"><small>Pendientes</small><strong><?= $totals['pendiente']?></strong></article><article class="card"><small>Aprobados</small><strong><?= $totals['aprobado']?></strong></article><article class="card"><small>Rechazados</small><strong><?= $totals['rechazado']?></strong></article></div>
<div class="filters"><span>Mostrar:</span><?php foreach (['todos'=>'Todos','pendiente'=>'Pendientes','aprobado'=>'Aprobados','rechazado'=>'Rechazados'] as $key=>$label): ?><a class="<?= $status===$key ? 'selected':'' ?>" href="?estado=<?=esc($key)?>"><?=esc($label)?></a><?php endforeach; ?> <a href="historial.php">Ver historial</a></div>
<div class="table-scroll"><table><thead><tr><th>Abogado</th><th>Matrícula</th><th>Ciudad</th><th>Aprobación</th><th>Cuenta</th><th>Documentos</th><th>Acciones</th></tr></thead><tbody>
<?php foreach ($items as $a): ?>
<tr><td><strong><?=esc($a['nombre'].' '.$a['apellido'])?></strong><br><small><?=esc($a['correo'])?></small></td><td><?=esc($a['numero_matricula'])?></td><td><?=esc($a['ciudad'])?></td><td><span class="tag"><?=esc($a['estado_aprobacion'])?></span></td><td><?=esc($a['estado_usuario'])?></td><td><a href="documentos.php?id=<?= (int)$a['id_abogado']?>">Ver (<?= (int)$a['documentos']?>)</a></td><td><div class="actions">
<?php foreach ([['aprobar','Aprobar'],['rechazar','Rechazar'],[$a['estado_usuario']==='activo'?'deshabilitar':'habilitar',$a['estado_usuario']==='activo'?'Deshabilitar':'Habilitar'],['eliminar','Eliminar']] as $act): ?>
<form method="post" action="accion.php" onsubmit="return confirm(<?=esc(json_encode('¿Confirmar '.$act[1].' a '.$a['nombre'].' '.$a['apellido'].'?', JSON_HEX_APOS|JSON_HEX_QUOT))?>)"><input type="hidden" name="csrf" value="<?=esc(csrf_token())?>"><input type="hidden" name="id_abogado" value="<?= (int)$a['id_abogado']?>"><input type="hidden" name="accion" value="<?=esc($act[0])?>"><button type="submit" class="<?= $act[0]==='eliminar' ? 'danger':'' ?>"><?=esc($act[1])?></button></form>
<?php endforeach; ?></div></td></tr>
<?php endforeach; ?>
<?php if (!$items): ?><tr><td colspan="7">Todavía no hay abogados para mostrar.</td></tr><?php endif; ?>
</tbody></table></div><p class="muted note">Eliminar borra la cuenta y sus datos relacionados. La confirmación es obligatoria. Usa Deshabilitar si quieres conservar su información.</p>
<?php render_footer(); ?>
