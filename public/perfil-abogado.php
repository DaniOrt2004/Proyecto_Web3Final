<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/shared/auth.php';

$visitante = usuario_actual();
$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$id || $id < 1) {
    http_response_code(400);
    exit('Identificador de abogado no válido.');
}

$stmt = db()->prepare("
    SELECT a.id_abogado, a.descripcion, a.experiencia_anios,
           a.ciudad, u.nombre, u.apellido,
           CASE
               WHEN u.correo LIKE 'demo-v1-%@legalconecta.test'
               THEN 1 ELSE 0
           END AS es_demo
    FROM abogados a
    INNER JOIN usuarios u ON u.id_usuario = a.id_usuario
    WHERE a.id_abogado = ?
      AND a.estado_aprobacion = 'aprobado'
      AND u.estado = 'activo'
    LIMIT 1
");

$stmt->execute([$id]);
$abogado = $stmt->fetch();

if (!$abogado) {
    http_response_code(404);
    exit('Este abogado no está disponible.');
}

$stmt = db()->prepare("
    SELECT e.nombre
    FROM abogado_especialidad ae
    JOIN especialidades e ON e.id_especialidad = ae.id_especialidad
    WHERE ae.id_abogado = ? AND e.estado = 'activo'
    ORDER BY e.nombre
");
$stmt->execute([$id]);
$especialidades = $stmt->fetchAll(PDO::FETCH_COLUMN);

$stmt = db()->prepare("
    SELECT id_servicio, titulo, descripcion, precio_referencial
    FROM servicios
    WHERE id_abogado = ? AND estado = 'activo'
    ORDER BY fecha_publicacion DESC
");
$stmt->execute([$id]);
$servicios = $stmt->fetchAll();

$stmt = db()->prepare("
    SELECT r.calificacion, r.comentario, r.fecha_resena,
           s.titulo AS servicio
    FROM resenas r
    JOIN solicitudes sol ON sol.id_solicitud = r.id_solicitud
    JOIN servicios s ON s.id_servicio = sol.id_servicio
    WHERE s.id_abogado = ?
    ORDER BY r.fecha_resena DESC, r.id_resena DESC
");
$stmt->execute([$id]);
$resenas = $stmt->fetchAll();

$totalResenas = count($resenas);
$promedio = $totalResenas
    ? array_sum(array_column($resenas, 'calificacion')) / $totalResenas
    : null;
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= esc($abogado['nombre'].' '.$abogado['apellido']) ?> | LegalConecta</title>
<style>
:root{
    --navy:#142640;
    --gold:#c9a66b;
    --paper:#f5f7fa;
    --muted:#687b8e;
    --line:#e4eaf0;
}
*{box-sizing:border-box}
body{
    margin:0;
    font-family:"Segoe UI",Arial,sans-serif;
    background:var(--paper);
    color:var(--navy);
}
a{text-decoration:none;color:inherit}
.wrap{width:min(1160px,calc(100% - 40px));margin:auto}
header{background:white;border-bottom:1px solid var(--line)}
.topbar{
    min-height:82px;
    display:flex;
    align-items:center;
    justify-content:space-between;
    gap:20px;
    flex-wrap:wrap;
}
.brand{
    display:flex;
    align-items:center;
    gap:12px;
    font-size:25px;
    font-weight:800;
}
.symbol{
    display:grid;
    place-items:center;
    width:42px;
    height:42px;
    border-radius:12px;
    background:var(--navy);
    color:var(--gold);
}
.accent{color:#b18b4d}
nav{display:flex;align-items:center;gap:24px;flex-wrap:wrap}
nav a{font-size:14px;font-weight:600}
.register{
    background:var(--navy);
    color:white;
    padding:13px 19px;
    border-radius:9px;
}
main{padding:30px 0 60px}
.back{
    display:inline-block;
    margin-bottom:24px;
    font-size:14px;
    font-weight:600;
    color:var(--muted);
}
.back:hover{color:var(--navy)}
.hero{
    background:linear-gradient(120deg,#142640,#263f60);
    color:white;
    padding:40px;
    border-radius:20px;
    margin-bottom:26px;
}
.identity{display:flex;align-items:center;gap:24px}
.avatar{
    width:100px;
    height:100px;
    flex-shrink:0;
    display:grid;
    place-items:center;
    border:1px solid #ffffff30;
    border-radius:20px;
    background:#ffffff12;
    color:var(--gold);
    font-size:36px;
    font-weight:800;
}
.verified{
    color:#e4c38a;
    font-size:12px;
    font-weight:700;
    letter-spacing:1.5px;
    text-transform:uppercase;
}
h1{
    font-family:Georgia,serif;
    font-size:42px;
    margin:10px 0;
    font-weight:500;
    overflow-wrap:anywhere;
}
.subtitle{color:#d7e0eb;line-height:1.6}
.stats{
    display:grid;
    grid-template-columns:repeat(3,1fr);
    gap:16px;
    margin-top:30px;
}
.stat{
    background:#ffffff0c;
    border:1px solid #ffffff20;
    padding:20px;
    border-radius:12px;
}
.stat small{display:block;color:#c6d3e2;margin-bottom:8px}
.stat strong{font-size:23px}
.rating{color:#e4c38a}
.layout{
    display:grid;
    grid-template-columns:minmax(0,2fr) minmax(0,1fr);
    gap:24px;
    align-items:start;
}
.card{
    background:white;
    border:1px solid var(--line);
    border-radius:16px;
    padding:28px;
    margin-bottom:24px;
    box-shadow:0 8px 25px #14264005;
}
h2{font-size:23px;margin:0 0 20px}
h3{font-size:18px;margin:0 0 12px}
.muted{color:var(--muted);line-height:1.75;overflow-wrap:anywhere}
.tag{
    display:inline-block;
    background:#f0f3f8;
    padding:10px 15px;
    border-radius:8px;
    margin:4px;
    font-size:14px;
    font-weight:600;
}
.service{
    border:1px solid var(--line);
    padding:22px;
    border-radius:12px;
    margin-top:16px;
}
.price-label{
    color:var(--muted);
    font-size:12px;
    margin-bottom:4px;
}
.price{
    color:var(--navy);
    font-size:27px;
    font-weight:800;
    margin:0 0 16px;
}
.button{
    display:inline-block;
    background:var(--gold);
    color:var(--navy);
    padding:13px 20px;
    border-radius:9px;
    font-weight:700;
    text-align:center;
}
.button:hover{background:#b99355}
.review{
    background:#f8fafc;
    border:1px solid var(--line);
    border-radius:12px;
    padding:20px;
    margin-top:15px;
}
.stars{color:#a68138;font-size:20px;letter-spacing:2px}
.comment{white-space:pre-wrap;overflow-wrap:anywhere;line-height:1.7}
footer{
    background:var(--navy);
    color:#d7e0eb;
    padding:28px 0;
    font-size:14px;
}
a:focus-visible{outline:3px solid #b18b4d;outline-offset:4px}
@media(max-width:800px){
    .layout{grid-template-columns:1fr}
    .hero{padding:26px}
    h1{font-size:32px}
    .topbar{padding:16px 0}
}
@media(max-width:550px){
    .wrap{width:calc(100% - 28px)}
    .identity{align-items:flex-start;gap:14px}
    .avatar{width:62px;height:62px;font-size:24px}
    h1{font-size:26px}
    .stats{grid-template-columns:1fr}
    .card{padding:20px}
    nav{gap:14px}
    .button{display:block}
}
</style>
<link rel="stylesheet" href="/assets/interfaz.css">
<style>
.hero {
    border-top: 4px solid #c9a66b;
    box-shadow: 0 15px 35px rgba(20,38,64,.12);
}
.identity {
    gap: 26px;
}
.identity > div:last-child {
    min-width: 0;
}
.hero .avatar {
    width: 120px;
    height: 120px;
    border-radius: 50%;
    border: 3px solid #c9a66b;
    overflow: hidden;
    background: #e8eef5;
}
.hero .avatar svg {
    width: 100%;
    height: 100%;
}
.stat {
    border-radius: 14px;
    background: rgba(255,255,255,.07);
}
.stat strong {
    overflow-wrap: anywhere;
}
.layout .card {
    border-radius: 18px;
    border-top: 3px solid #c9a66b;
    box-shadow: 0 8px 25px rgba(20,38,64,.05);
}
.layout h2 {
    padding-bottom: 14px;
    border-bottom: 1px solid #e4eaf0;
}
.service {
    background: #fcfdff;
    border-radius: 14px;
}
.service .button {
    background: #142640;
    color: #ffffff;
    padding: 14px 24px;
}
.service .button:hover {
    background: #263f60;
}
.price {
    color: #142640;
    font-size: 30px;
}
.tag {
    background: #edf2f7;
    border: 1px solid #dce4ed;
    color: #203a59;
    line-height: 1.5;
    overflow-wrap: anywhere;
}
.review {
    border-left: 3px solid #c9a66b;
    background: #fafbfd;
}
.back {
    background: white;
    padding: 12px 18px;
    border: 1px solid #e4eaf0;
    border-radius: 9px;
}
@media(max-width:550px) {
    .hero .avatar {
        width: 76px;
        height: 76px;
    }
    .identity {
        gap: 14px;
    }
    .hero {
        padding: 22px;
    }
    .service {
        padding: 16px;
    }
    .service .button {
        width: 100%;
    }
}
</style>
</head>
<body>

<?php render_menu_publico($visitante); ?>

<main class="wrap">

<a class="back" href="/index.html#abogados">
    ← Volver al directorio de abogados
</a>

<div class="lc-demo-banner lc-demo-profile" role="note">
    <strong>Proyecto académico de demostración</strong>
    <?php if ((bool)$abogado['es_demo']): ?>
        <p>Este perfil es ficticio. Sus servicios, experiencia y reseñas corresponden a datos de demostración.</p>
    <?php else: ?>
        <p>Esta plataforma es un prototipo universitario y no ofrece asesoramiento jurídico real.</p>
    <?php endif; ?>
    <p>No introduzcas información legal o personal sensible.</p>
</div>

<section class="hero">
    <div class="identity">
        <div class="avatar" aria-hidden="true">
    <?php
    $tonos = ["#203a59", "#435b70", "#344b40", "#665547", "#4d526b"];
    $tono = $tonos[(int)$abogado['id_abogado'] % count($tonos)];
    ?>
    <svg viewBox="0 0 100 100" xmlns="http://www.w3.org/2000/svg">
        <rect width="100" height="100" fill="#e8eef5"/>
        <circle cx="50" cy="35" r="20" fill="#c9a66b"/>
        <path d="M12 100V88Q12 61 50 61Q88 61 88 88V100Z"
              fill="<?= esc($tono) ?>"/>
        <path d="M36 64L50 84L64 64" fill="#ffffff"/>
        <path d="M47 78H53L56 96H44Z" fill="#c9a66b"/>
    </svg>
</div>
        <div>
                        <?php if ((bool)$abogado['es_demo']): ?>
                <span class="lc-demo-tag">Perfil de demostración</span>
            <?php else: ?>
                <div class="verified">Perfil profesional aprobado</div>
            <?php endif; ?>
            <h1><?= esc($abogado['nombre'].' '.$abogado['apellido']) ?></h1>
            <div class="subtitle">
                <?= esc($especialidades ? implode(' · ', $especialidades) : 'Profesional jurídico') ?>
                · <?= esc($abogado['ciudad'] ?? 'Ciudad no indicada') ?>
            </div>
        </div>
    </div>

    <div class="stats">
        <div class="stat">
            <small>Experiencia profesional</small>
            <strong><?= (int)$abogado['experiencia_anios'] ?> años</strong>
        </div>
        <div class="stat">
            <small>Calificación promedio</small>
            <strong class="rating">
                <?= $promedio !== null ? '★ '.number_format($promedio,1).' / 5' : 'Sin calificaciones' ?>
            </strong>
        </div>
        <div class="stat">
            <small>Opiniones recibidas</small>
            <strong><?= $totalResenas ?></strong>
        </div>
    </div>
</section>

<div class="layout">

<div>
    <section class="card">
        <h2>Sobre el abogado</h2>
        <p class="muted">
            <?= !empty($abogado['descripcion'])
                ? nl2br(esc($abogado['descripcion']))
                : 'Este profesional todavía no ha registrado una descripción.' ?>
        </p>
    </section>

    <section class="card">
        <h2>Servicios jurídicos disponibles</h2>

        <?php if (!$servicios): ?>
            <p class="muted">Este abogado todavía no tiene servicios activos publicados.</p>
        <?php else: ?>
            <?php foreach ($servicios as $servicio): ?>
                <article class="service">
                    <h3><?= esc($servicio['titulo']) ?></h3>
                    <p class="muted"><?= nl2br(esc($servicio['descripcion'])) ?></p>

                    <?php if ($servicio['precio_referencial'] !== null): ?>
                        <p class="price-label">Precio referencial</p>
                        <p class="price">Bs <?= number_format((float)$servicio['precio_referencial'],2,'.',',') ?></p>
                    <?php else: ?>
                        <p class="muted">Precio a consultar</p>
                    <?php endif; ?>

                    <?php if (!$visitante || $visitante['rol'] === 'cliente'): ?>
                    <a class="button" href="/solicitar-servicio.php?id=<?= (int)$servicio['id_servicio'] ?>">
                        Solicitar servicio →
                    </a>
                    <?php else: ?><p class="muted">Disponible para cuentas de cliente.</p><?php endif; ?>
                </article>
            <?php endforeach; ?>
        <?php endif; ?>
    </section>

    <section class="card">
        <h2>Opiniones de clientes</h2>

        <?php if (!$resenas): ?>
            <p class="muted">Todavía no existen reseñas para este abogado.</p>
        <?php else: ?>
            <?php foreach ($resenas as $resena): ?>
                <?php $nota = max(1,min(5,(int)$resena['calificacion'])); ?>
                <div class="review">
                    <div class="stars" aria-label="<?= $nota ?> de 5 estrellas">
                        <?= str_repeat('★',$nota).str_repeat('☆',5-$nota) ?>
                    </div>
                    <p class="comment"><?= esc($resena['comentario'] ?? 'Sin comentario.') ?></p>
                    <p class="muted"><?= esc($resena['servicio']) ?></p>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </section>
</div>

<aside>
    <section class="card">
        <h2>Especialidades jurídicas</h2>

        <?php if (!$especialidades): ?>
            <p class="muted">Aún no se registraron especialidades.</p>
        <?php else: ?>
            <?php foreach ($especialidades as $especialidad): ?>
                <span class="tag"><?= esc($especialidad) ?></span>
            <?php endforeach; ?>
        <?php endif; ?>
    </section>

    <section class="card">
        <h2>Información profesional</h2>
        <p class="muted"><strong>Ciudad:</strong><br><?= esc($abogado['ciudad'] ?? 'No indicada') ?></p>
        <p class="muted"><strong>Experiencia:</strong><br><?= (int)$abogado['experiencia_anios'] ?> años</p>
        <p class="muted"><strong>Estado:</strong><br>Perfil aprobado dentro de la plataforma académica.</p>
    </section>

    <section class="card">
        <h2>¿Cómo solicitar un servicio?</h2>
        <p class="muted">Selecciona un servicio, inicia sesión como cliente si es necesario y envía tu solicitud al profesional.</p>
    </section>
</aside>

</div>
</main>

<footer>
    <div class="wrap">
        LegalConecta · Plataforma de servicios jurídicos
    </div>
</footer>

</body>
</html>