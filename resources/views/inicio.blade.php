<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  @vite(['resources/css/app.css', 'resources/js/app.js'])
  <meta name="description" content="Encuentra servicios jurÃ­dicos y consulta perfiles profesionales en LegalConecta.">
  <title>LegalConecta | Encuentra asesorÃ­a jurÃ­dica</title>
  <link rel="stylesheet" href="/assets/legalconecta.css">
  <style>
    :root{--navy:#142640;--navy2:#203a59;--gold:#c9a66b;--ink:#1b2e46;--muted:#687b8e;--line:#e4eaf0;--paper:#f5f7fa}
    html{scroll-behavior:smooth}body{margin:0;background:var(--paper);color:var(--ink);font-family:"Segoe UI",Arial,sans-serif}
    button,input,select{font:inherit}a{text-decoration:none}button{cursor:pointer}
    .wrap{width:min(1160px,calc(100% - 40px));margin:auto}
    .site-header{background:#fff;border-bottom:1px solid #e5e9ee;position:relative;z-index:2}
    .topbar{min-height:82px;display:flex;gap:22px;align-items:center;justify-content:space-between}
    .brand{display:flex;gap:12px;align-items:center;color:var(--navy);font-size:24px;font-weight:800;letter-spacing:-.8px}
    .brand-symbol{display:grid;place-items:center;width:41px;height:41px;border-radius:12px;background:var(--navy);color:var(--gold)}
    .brand-accent{color:#b18b4d}
    .navlinks{display:flex;align-items:center;gap:29px}.navlinks a{font-size:14px;color:#40536b;font-weight:600}.navlinks a:hover,.simple-link:hover{color:#a57b3a}
    .navlinks .register-link{background:var(--navy);color:#fff;padding:13px 19px;border-radius:9px}.navlinks .register-link:hover{background:var(--navy2);color:#fff}
    .hero{background:var(--navy);color:#fff;position:relative;overflow:hidden}
    .hero:before{content:"";position:absolute;right:-170px;top:-250px;width:660px;height:660px;border:1px solid rgba(201,166,107,.24);border-radius:50%;box-shadow:0 0 0 80px rgba(201,166,107,.025),0 0 0 170px rgba(201,166,107,.025)}
    .hero-inner{position:relative;display:grid;grid-template-columns:1.1fr .9fr;align-items:center;gap:55px;min-height:475px;padding-top:58px;padding-bottom:74px}
    .eyebrow{display:inline-flex;gap:8px;align-items:center;color:#ead4aa;font-size:12px;font-weight:800;letter-spacing:2.2px;text-transform:uppercase}
    .eyebrow:before{content:"";width:25px;height:2px;background:var(--gold)}
    h1{font-family:Georgia,"Times New Roman",serif;font-size:clamp(40px,4.4vw,65px);font-weight:500;line-height:1.12;letter-spacing:-1.6px;margin:23px 0}
    .accent{color:#e1bd80}.hero-copy{font-size:16px;line-height:1.8;color:#d7e0ec;max-width:510px}
    .hero-actions{display:flex;gap:14px;align-items:center;flex-wrap:wrap;margin-top:30px}
    .cta-primary{display:inline-flex;align-items:center;gap:12px;background:var(--gold);color:var(--navy);font-weight:800;border-radius:9px;padding:15px 22px}
    .cta-primary:hover{background:#e0bc7e}.cta-secondary{color:#fff;font-weight:700;padding:14px 4px}.cta-secondary:hover{color:#e1bd80}
    .hero-art{width:100%;max-width:450px;justify-self:center;position:relative;aspect-ratio:1.15;background:linear-gradient(140deg,#334c6a,#182d49);border:1px solid rgba(255,255,255,.13);border-radius:24px;box-shadow:0 30px 90px rgba(0,0,0,.2);display:grid;place-items:center}
    .hero-art:before{content:"";position:absolute;inset:16px;border:1px solid rgba(255,255,255,.1);border-radius:16px}
    .art-inner{position:relative;text-align:center}.art-symbol{width:min(220px,65%);height:auto;color:#d9ba7e;filter:drop-shadow(0 7px 14px rgba(0,0,0,.18))}
    .art-label{display:block;color:#e5d0ad;font-size:11px;letter-spacing:3px;text-transform:uppercase;margin-top:15px}
    .art-corner{position:absolute;bottom:22px;left:24px;right:24px;display:flex;justify-content:space-between;color:#b6c5d6;font-size:11px}
    .search-panel{position:relative;margin-top:-44px;z-index:1}
    .search-card{background:white;box-shadow:0 15px 45px rgba(18,42,69,.12);border:1px solid #e8ecf0;border-radius:16px;padding:26px 30px}
    .search-heading{font-size:16px;font-weight:800;margin:0 0 18px}.search-grid{display:grid;grid-template-columns:1.2fr 1fr 1fr auto;gap:12px;align-items:end}
    .field label{display:block;font-size:12px;font-weight:800;color:#5a697a;margin-bottom:8px}
    .field input,.field select{width:100%;min-width:0;background:#fbfcfe;border:1px solid #dfe5eb;border-radius:9px;padding:13px 12px;color:#2c3e53;height:47px}
    .field input:focus,.field select:focus{outline:2px solid #c9a66b;outline-offset:1px}
    .search-button{border:0;background:var(--navy);color:#fff;height:47px;border-radius:9px;padding:0 25px;font-weight:800}.search-button:hover{background:#254566}
    .section{padding:77px 0 58px;scroll-margin-top:30px}.section-title{font-family:Georgia,"Times New Roman",serif;font-size:clamp(29px,3vw,40px);font-weight:500;letter-spacing:-.5px;margin:8px 0}
    .section-top{display:flex;justify-content:space-between;gap:22px;align-items:end;margin-bottom:30px}.section-subtitle{color:var(--muted);line-height:1.7;margin:10px 0 0}
    .result-counter{white-space:nowrap;color:#66778b;font-size:13px;background:#e9eef3;border-radius:20px;padding:8px 13px}
    .lista-abogados{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:19px}
    .tarjeta{background:white;border:1px solid #e4e9ef;border-radius:15px;padding:24px;display:flex;flex-direction:column;gap:13px;box-shadow:0 5px 20px rgba(20,38,64,.035);transition:transform .2s,box-shadow .2s}
    .tarjeta:hover{transform:translateY(-3px);box-shadow:0 13px 30px rgba(20,38,64,.09)}
    .lawyer-head{display:flex;align-items:center;gap:12px}.avatar{width:55px;height:55px;border-radius:14px;background:#edf1f6;display:grid;place-items:center;color:var(--navy);font-size:21px;font-weight:800;flex:0 0 auto}
    .tarjeta h3{margin:0;font-size:17px;color:var(--navy)}.lawyer-role{font-size:12px;color:var(--muted);margin:4px 0 0}
    .specialty-line{color:#49617d;font-size:13px;font-weight:600;min-height:34px}.lawyer-meta{color:#62758b;font-size:13px;display:flex;align-items:center;gap:8px}
    .rating{font-size:13px;font-weight:700;color:#9e783b;background:#fcf8f0;padding:10px 12px;border-radius:8px;margin-top:auto}
    .profile-btn{display:block;background:var(--navy);color:#fff;text-align:center;padding:12px;border-radius:8px;font-weight:700;font-size:14px;margin-top:4px}.profile-btn:hover{background:var(--navy2);color:white}
    .empty-state{grid-column:1/-1;background:#fff;border:1px dashed #c8d3de;border-radius:12px;padding:30px;color:#536a80}
    .steps-section{background:#fff;border-top:1px solid #e6ebf0;border-bottom:1px solid #e6ebf0;padding:70px 0;scroll-margin-top:30px}
    .steps{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:18px;margin-top:30px}.step{padding:24px;background:#f7f9fb;border:1px solid #e6ebf0;border-radius:14px}
    .step-num{display:grid;place-items:center;width:39px;height:39px;border-radius:10px;background:#eae0cd;color:#8d6932;font-weight:800}.step h3{font-size:17px;color:var(--navy);margin:19px 0 8px}.step p{color:var(--muted);font-size:14px;line-height:1.7;margin:0}
    .cta-band{background:#eaeff4;padding:52px 0}.cta-band-inner{display:flex;align-items:center;justify-content:space-between;gap:25px}.cta-band h2{font:normal 30px Georgia,serif;margin:0 0 10px}.cta-band p{color:#61758b;margin:0}
    .site-footer{background:#102139;color:#d5dfeb;padding:32px 0}.footer-row{display:flex;justify-content:space-between;align-items:center;gap:15px;flex-wrap:wrap}.footer-row a{color:#e1bd80}.footer-row p{font-size:12px;color:#b1c0d0;margin:7px 0 0}
    @media(max-width:900px){.hero-inner{grid-template-columns:1fr .75fr;gap:25px}.lista-abogados{grid-template-columns:repeat(2,minmax(0,1fr))}.search-grid{grid-template-columns:repeat(2,minmax(0,1fr))}.search-button{width:100%}}
    @media(max-width:700px){.topbar{padding:14px 0;align-items:flex-start;flex-direction:column;gap:17px}.navlinks{gap:16px;flex-wrap:wrap}.navlinks a{font-size:13px}.hero-inner{grid-template-columns:1fr;padding-top:50px;padding-bottom:86px;gap:27px}.hero-art{max-width:320px;aspect-ratio:1.65}.art-symbol{width:115px}.art-label{font-size:9px}.hero:before{right:-400px}.search-card{padding:21px}.section{padding:55px 0}.section-top{display:block}.result-counter{display:inline-block;margin-top:16px}.steps{grid-template-columns:1fr}.cta-band-inner{align-items:flex-start;flex-direction:column}}
    @media(max-width:530px){.wrap{width:min(100% - 28px,1160px)}.brand{font-size:22px}.hero h1{font-size:42px}.search-grid,.lista-abogados{grid-template-columns:1fr}.search-button{width:100%}.section-title{font-size:30px}}
    @media(prefers-reduced-motion:reduce){html{scroll-behavior:auto}.tarjeta{transition:none}}
  </style>
<link rel="stylesheet" href="/assets/interfaz.css">
<style>
.lista-abogados {
    gap: 24px;
}
.tarjeta {
    padding: 25px;
    border-radius: 18px;
    border-top: 3px solid #c9a66b;
    gap: 16px;
}
.lawyer-head {
    gap: 16px;
    padding-bottom: 16px;
    border-bottom: 1px solid #e4eaf0;
}
.avatar {
    width: 78px;
    height: 78px;
    border-radius: 50%;
    background: #e8eef5;
    border: 2px solid #c9a66b;
    overflow: hidden;
}
.avatar svg {
    width: 100%;
    height: 100%;
}
.tarjeta h3 {
    font-size: 19px;
    line-height: 1.4;
}
.specialty-line {
    background: #eef2f7;
    color: #203a59;
    padding: 12px;
    border-radius: 9px;
    line-height: 1.6;
}
.lawyer-meta {
    font-size: 14px;
}
.rating {
    padding: 12px;
}
.profile-btn {
    padding: 14px;
    border-radius: 10px;
}
</style>
<style>
.search-grid {
    grid-template-columns: repeat(3,minmax(0,1fr));
    gap: 18px;
}
.search-grid input,
.search-grid select {
    box-sizing: border-box;
}
.search-actions {
    grid-column: 1 / -1;
    display: flex;
    justify-content: flex-end;
    gap: 12px;
    flex-wrap: wrap;
}
.clear-button {
    background: white;
    color: #142640;
    border: 1px solid #c9a66b;
    border-radius: 9px;
    padding: 12px 22px;
    font-weight: 700;
}
.clear-button:hover {
    background: #f4eee3;
}
@media(max-width: 850px) {
    .search-grid {
        grid-template-columns: repeat(2,minmax(0,1fr));
    }
}
@media(max-width: 530px) {
    .search-grid {
        grid-template-columns: 1fr;
    }
    .search-actions button {
        width: 100%;
    }
}
</style>
</head>
<body>
  <header class="site-header">
    <div class="wrap topbar">
      <a class="brand" href="/#inicio" aria-label="LegalConecta, inicio">
        <span class="brand-symbol" aria-hidden="true">Â§</span>
        <span>Legal<span class="brand-accent">Conecta</span></span>
      </a>
      <nav class="navlinks" aria-label="NavegaciÃ³n principal">
        <a href="#inicio">Inicio</a>
        <a href="#abogados">Buscar abogados</a>
        <a href="#como-funciona">CÃ³mo funciona</a>
        <a href="/login.php">Iniciar sesiÃ³n</a>
        <a class="register-link" href="/registro.php">Crear cuenta</a>
      </nav>
    </div>
  </header>

    <div class="lc-demo-banner" role="note">
      <div class="wrap">
          <strong>Proyecto acadÃ©mico de demostraciÃ³n</strong>
          <p>LegalConecta es un prototipo universitario. Los perfiles, servicios y reseÃ±as de ejemplo son ficticios. No constituye una oferta real de asesoramiento jurÃ­dico. No introduzcas informaciÃ³n legal o personal sensible.</p>
      </div>
  </div>
<section class="hero" id="inicio">
    <div class="wrap hero-inner">
      <div>
        <span class="eyebrow">Plataforma de servicios jurÃ­dicos</span>
        <h1>La asesorÃ­a legal que buscas, <span class="accent">en un solo lugar.</span></h1>
        <p class="hero-copy">Explora perfiles de abogados, consulta sus especialidades y solicita servicios jurÃ­dicos desde una misma plataforma.</p>
        <div class="hero-actions">
          <a class="cta-primary" href="#abogados">Explorar abogados <span aria-hidden="true">â†’</span></a>
          <a class="cta-secondary" href="#como-funciona">Conoce cÃ³mo funciona</a>
        </div>
      </div>
      <div class="hero-art" aria-hidden="true">
        <div class="art-inner">
          <svg class="art-symbol" viewBox="0 0 220 220" fill="none" xmlns="http://www.w3.org/2000/svg">
            <path d="M110 35V167M53 80H167M110 35L94 51M110 35L126 51" stroke="currentColor" stroke-width="7" stroke-linecap="round" stroke-linejoin="round"/>
            <path d="M53 80L30 126H76L53 80ZM167 80L144 126H190L167 80Z" stroke="currentColor" stroke-width="5" stroke-linejoin="round"/>
            <path d="M28 126C28 140 78 140 78 126M142 126C142 140 192 140 192 126" stroke="currentColor" stroke-width="5" stroke-linecap="round"/>
            <path d="M82 168H138M66 185H154" stroke="currentColor" stroke-width="8" stroke-linecap="round"/>
            <path d="M110 35V24" stroke="currentColor" stroke-width="6" stroke-linecap="round"/>
          </svg>
          <span class="art-label">Servicios jurÃ­dicos</span>
        </div>
        <div class="art-corner"><span>LegalConecta</span><span>Consulta Â· Conecta Â· Solicita</span></div>
      </div>
    </div>
  </section>

  <div class="search-panel" id="buscar">
    <div class="wrap">
      <div class="search-card">
        <p class="search-heading">Encuentra un profesional para tu consulta</p>
        <form class="search-grid" id="formBusqueda" role="search">
          <div class="field"><label for="buscarNombre">Nombre del abogado</label><input id="buscarNombre" type="search" placeholder="Ej. Roberto Vargas" autocomplete="off"></div>
          <div class="field"><label for="buscarEspecialidad">Especialidad jurÃ­dica</label><select id="buscarEspecialidad"><option value="">Todas las especialidades</option><option value="Derecho Penal">Derecho Penal</option><option value="Derecho Civil">Derecho Civil</option><option value="Derecho Familiar">Derecho Familiar</option><option value="Derecho Laboral">Derecho Laboral</option><option value="Derecho Comercial">Derecho Comercial</option><option value="Derecho Administrativo">Derecho Administrativo</option></select></div>
          <div class="field"><label for="buscarCiudad">Ciudad</label><input id="buscarCiudad" type="search" placeholder="Todas las ciudades" autocomplete="off"></div>
          <div class="field">
<label for="buscarExperiencia">Experiencia mÃ­nima</label>
<select id="buscarExperiencia">
<option value="0">Cualquier experiencia</option>
<option value="3">3 aÃ±os o mÃ¡s</option>
<option value="5">5 aÃ±os o mÃ¡s</option>
<option value="10">10 aÃ±os o mÃ¡s</option>
</select>
</div>

<div class="field">
<label for="buscarCalificacion">CalificaciÃ³n mÃ­nima</label>
<select id="buscarCalificacion">
<option value="0">Todas las calificaciones</option>
<option value="3">3 estrellas o mÃ¡s</option>
<option value="4">4 estrellas o mÃ¡s</option>
<option value="4.5">4.5 estrellas o mÃ¡s</option>
</select>
</div>

<div class="field">
<label for="ordenAbogados">Ordenar por</label>
<select id="ordenAbogados">
<option value="nombre">Nombre</option>
<option value="calificacion">Mejor calificaciÃ³n</option>
<option value="experiencia">Mayor experiencia</option>
<option value="resenas">MÃ¡s reseÃ±as</option>
</select>
</div>

<div class="search-actions">
<button class="search-button" type="submit">Buscar abogados</button>
<button class="clear-button" type="button" id="limpiarFiltros">Limpiar filtros</button>
</div>
        </form>
      </div>
    </div>
  </div>

  <main>
    <section class="section" id="abogados">
      <div class="wrap">
        <div class="section-top">
          <div><span class="eyebrow" style="color:#9f783e">Directorio profesional</span><h2 class="section-title">Abogados disponibles</h2><p class="section-subtitle">Consulta los perfiles de los profesionales aprobados en LegalConecta.</p></div>
          <span id="contadorResultados" class="result-counter" role="status" aria-live="polite">Cargando resultados...</span>
        </div>
        <div id="directorio-vue" aria-live="polite"></div>
      </div>
    </section>
    <section class="steps-section" id="como-funciona">
      <div class="wrap">
        <span class="eyebrow" style="color:#9f783e">Proceso sencillo</span><h2 class="section-title">CÃ³mo funciona LegalConecta</h2>
        <div class="steps">
          <article class="step"><span class="step-num">01</span><h3>Busca un abogado</h3><p>Filtra por nombre, especialidad o ciudad y revisa los perfiles disponibles.</p></article>
          <article class="step"><span class="step-num">02</span><h3>Consulta sus servicios</h3><p>Revisa la informaciÃ³n profesional, las publicaciones y las reseÃ±as existentes.</p></article>
          <article class="step"><span class="step-num">03</span><h3>EnvÃ­a tu solicitud</h3><p>Crea una cuenta de cliente y solicita el servicio jurÃ­dico que necesites.</p></article>
        </div>
      </div>
    </section>
    <section class="cta-band"><div class="wrap cta-band-inner"><div><h2>Â¿Eres abogado y quieres ofrecer tus servicios?</h2><p>RegÃ­strate y completa tu perfil profesional para solicitar su aprobaciÃ³n.</p></div><a class="cta-primary" href="/registro.php">Registrarme como abogado <span aria-hidden="true">â†’</span></a></div></section>
  </main>
  <footer class="site-footer"><div class="wrap footer-row"><div><strong>LegalConecta</strong><p>Proyecto universitario Â· Plataforma de servicios jurÃ­dicos</p></div><a href="/#inicio">Volver al inicio â†‘</a></div></footer>

  
<script>
fetch('/api-sesion.php',{credentials:'same-origin',cache:'no-store'}).then(r=>{if(!r.ok)throw Error();return r.text()}).then(html=>{const doc=new DOMParser().parseFromString(html,'text/html');const menu=doc.querySelector('.lc-top');const header=document.querySelector('header');if(menu&&header)header.replaceWith(menu);}).catch(()=>{});
</script>
<script src="/assets/notificaciones.js" defer></script>
</body>
</html>
