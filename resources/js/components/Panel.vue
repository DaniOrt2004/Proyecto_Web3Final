<script setup>
import { computed, onMounted, onUnmounted, reactive, ref } from 'vue';

const root = document.getElementById('panel-app');
const role = root?.dataset.role ?? 'cliente';
const user = root?.dataset.nombre ?? '';
const busy = ref(false), error = ref(''), notice = ref(''), tab = ref('inicio');
const services = ref([]), requests = ref([]), lawyers = ref([]), stats = ref(null), notifications = ref([]);
const clients = ref([]), adminRequests = ref([]), reviews = ref([]);
const documents = ref([]), selectedLawyer = ref(null);
const profile = reactive({ titulo: '', descripcion: '', precio_referencial: '' });
const lawyerProfile = reactive({ numero_matricula: '', descripcion: '', experiencia_anios: 0, ciudad: '', telefono_profesional: '' });
const caseId = ref(null), messages = ref([]), payments = ref(null);
const chat = reactive({ contenido: '', imagen: null, monto: '', monto_acordado: '' });
let poller;
const csrf = () => document.querySelector('meta[name="csrf-token"]')?.content ?? '';
const json = async (url, method = 'GET', body = null) => {
    const opts = { method, credentials: 'same-origin', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf() } };
    if (body instanceof FormData) opts.body = body;
    else if (body) { opts.headers['Content-Type'] = 'application/json'; opts.body = JSON.stringify(body); }
    const response = await fetch(url, opts); const data = await response.json().catch(() => ({}));
    if (!response.ok) throw new Error(data.message ?? 'No se pudo completar la operación.');
    return data;
};

const visibleTabs = computed(() => role === 'administrador'
    ? [['inicio', 'Resumen'], ['abogados', 'Abogados'], ['clientes', 'Clientes'], ['servicios', 'Servicios'], ['solicitudes', 'Solicitudes'], ['resenas', 'Reseñas']] : role === 'abogado'
        ? [['inicio', 'Resumen'], ['solicitudes', 'Solicitudes'], ['servicios', 'Mis servicios'], ['perfil', 'Perfil y documentos']]
        : [['inicio', 'Resumen'], ['servicios', 'Buscar servicios'], ['solicitudes', 'Mis solicitudes']]);

async function cargar() {
    error.value = '';
    try {
        if (role === 'administrador') {
            if (tab.value === 'clientes') clients.value = (await json('/admin/api/usuarios?rol=cliente')).usuarios.data;
            else if (tab.value === 'servicios') services.value = (await json('/admin/api/servicios')).servicios.data;
            else if (tab.value === 'solicitudes') adminRequests.value = (await json('/admin/api/solicitudes')).solicitudes.data;
            else if (tab.value === 'resenas') reviews.value = (await json('/admin/api/resenas')).resenas.data;
            else [stats.value, lawyers.value] = await Promise.all([json('/admin/api/dashboard'), json('/admin/api/abogados').then(x => x.abogados.data)]);
        } else {
            const [requestData] = await Promise.all([json('/api-solicitudes.php')]); requests.value = requestData.solicitudes;
            if (role === 'abogado') {
                services.value = (await json('/api-servicios.php')).servicios;
                const data = await json('/api-abogado/perfil'); Object.assign(lawyerProfile, data.perfil); documents.value = data.documentos;
            }
            else services.value = (await json('/api-servicios.php')).servicios;
        }
    } catch (e) { error.value = e.message; }
}

async function solicitar(service) {
    const mensaje = window.prompt(`Describe brevemente tu consulta sobre “${service.titulo}”:`);
    if (mensaje === null) return;
    busy.value = true; error.value = '';
    try { const result = await json('/api-solicitudes.php', 'POST', { id_servicio: service.id_servicio, mensaje }); notice.value = result.message; await cargar(); }
    catch (e) { error.value = e.message; } finally { busy.value = false; }
}

async function estadoSolicitud(id, estado) {
    try { notice.value = (await json(`/api-solicitudes.php/${id}`, 'PATCH', { estado })).message; await cargar(); }
    catch (e) { error.value = e.message; }
}

async function crearServicio() {
    try { notice.value = (await json('/api-servicios.php', 'POST', profile)).message; Object.assign(profile, { titulo: '', descripcion: '', precio_referencial: '' }); await cargar(); }
    catch (e) { error.value = e.message; }
}

async function actualizarServicio(service) {
    try { await json(`/api-servicios.php/${service.id_servicio}`, 'PUT', { titulo: service.titulo, descripcion: service.descripcion, precio_referencial: service.precio_referencial, estado: service.estado === 'activo' ? 'inactivo' : 'activo' }); await cargar(); }
    catch (e) { error.value = e.message; }
}

async function decidirAbogado(lawyer, estado_aprobacion) {
    try { await json(`/admin/api/abogados/${lawyer.id_abogado}`, 'PATCH', { estado_aprobacion }); await cargar(); }
    catch (e) { error.value = e.message; }
}

async function cambiarUsuario(account) {
    const estado = account.estado === 'activo' ? 'inactivo' : 'activo';
    try { notice.value = (await json(`/admin/api/usuarios/${account.id_usuario}`, 'PATCH', { estado })).message; await cargar(); }
    catch (e) { error.value = e.message; }
}

async function cambiarEstadoAbogado(abogado) {
    const estado = abogado.estado_usuario === 'activo' ? 'inactivo' : 'activo';
    try { notice.value = (await json(`/admin/api/usuarios/${abogado.id_usuario}`, 'PATCH', { estado })).message; await cargar(); }
    catch (e) { error.value = e.message; }
}

async function cambiarServicioAdmin(service) {
    const estado = service.estado === 'activo' ? 'inactivo' : 'activo';
    try { notice.value = (await json(`/admin/api/servicios/${service.id_servicio}`, 'PATCH', { estado })).message; await cargar(); }
    catch (e) { error.value = e.message; }
}

async function moderarResena(review) {
    const estado_moderacion = review.estado_moderacion === 'visible' ? 'oculta' : 'visible';
    try { notice.value = (await json(`/admin/api/resenas/${review.id_resena}`, 'PATCH', { estado_moderacion })).message; await cargar(); }
    catch (e) { error.value = e.message; }
}

async function guardarPerfil() {
    try { notice.value = (await json('/api-abogado/perfil', 'PUT', lawyerProfile)).message; }
    catch (e) { error.value = e.message; }
}

async function subirDocumento() {
    const file = document.getElementById('documento-profesional')?.files?.[0]; if (!file) return;
    const body = new FormData(); body.append('archivo', file); body.append('tipo_documento', document.getElementById('tipo-documento').value);
    try { notice.value = (await json('/api-abogado/documentos', 'POST', body)).message; await cargar(); }
    catch (e) { error.value = e.message; }
}

async function verDocumentos(lawyer) {
    selectedLawyer.value = lawyer;
    try { documents.value = (await json(`/admin/api/abogados/${lawyer.id_abogado}/documentos`)).documentos; }
    catch (e) { error.value = e.message; }
}

async function revisarDocumento(doc, estado_revision) {
    try { notice.value = (await json(`/admin/api/documentos/${doc.id_documento}`, 'PATCH', { estado_revision })).message; await verDocumentos(selectedLawyer.value); }
    catch (e) { error.value = e.message; }
}

async function abrirCaso(request) {
    caseId.value = request.id_solicitud; tab.value = 'caso';
    await cargarCaso(); clearInterval(poller); poller = setInterval(cargarCaso, 5000);
}

async function cargarCaso() {
    if (!caseId.value) return;
    try {
        const [chatData, paymentData] = await Promise.all([
            json(`/api-casos/${caseId.value}/mensajes`), json(`/api-casos/${caseId.value}/pagos`),
        ]);
        messages.value = chatData.mensajes; payments.value = paymentData;
        await json(`/api-casos/${caseId.value}/mensajes/leidos`, 'POST', {});
    } catch (e) { error.value = e.message; clearInterval(poller); }
}

async function enviarMensaje() {
    const body = new FormData(); if (chat.contenido) body.append('contenido', chat.contenido); if (chat.imagen) body.append('imagen', chat.imagen);
    try { await json(`/api-casos/${caseId.value}/mensajes`, 'POST', body); chat.contenido = ''; chat.imagen = null; await cargarCaso(); }
    catch (e) { error.value = e.message; }
}

async function guardarMonto() {
    try { await json(`/api-casos/${caseId.value}/monto`, 'PUT', { monto_acordado: chat.monto_acordado }); await cargarCaso(); }
    catch (e) { error.value = e.message; }
}

async function subirQr() {
    const body = new FormData(); if (chat.qr) body.append('qr', chat.qr);
    try { notice.value = (await json('/api-abogado/qr', 'POST', body)).message; }
    catch (e) { error.value = e.message; }
}

async function registrarPago() {
    const body = new FormData(); body.append('monto', chat.monto); if (chat.comprobante) body.append('comprobante', chat.comprobante);
    if (chat.referencia) body.append('referencia', chat.referencia);
    try { notice.value = (await json(`/api-casos/${caseId.value}/pagos`, 'POST', body)).message; chat.monto = ''; await cargarCaso(); }
    catch (e) { error.value = e.message; }
}

async function revisarPago(payment, estado) {
    try { await json(`/api-casos/${caseId.value}/pagos/${payment.id_pago}`, 'PATCH', { estado }); await cargarCaso(); }
    catch (e) { error.value = e.message; }
}

async function cargarNotificaciones() {
    try { notifications.value = (await json('/api-notificaciones.php')).notificaciones; } catch { /* La migración de notificaciones puede estar pendiente. */ }
}

onMounted(() => { cargar(); cargarNotificaciones(); poller = setInterval(cargarNotificaciones, 30000); });
onUnmounted(() => clearInterval(poller));
</script>

<template>
  <div class="panel-shell">
    <aside class="sidebar"><a class="brand" href="/">Legal<span>Conecta</span></a><p class="identity">{{ user }}<small>{{ role }}</small></p>
      <nav><button v-for="item in visibleTabs" :key="item[0]" :class="{ active: tab === item[0] }" @click="tab = item[0]; caseId = null; cargar()">{{ item[1] }}</button></nav>
      <div class="side-bottom"><button @click="tab = 'avisos'; cargarNotificaciones()">Notificaciones <span v-if="notifications.filter(n => !n.leido_at).length">{{ notifications.filter(n => !n.leido_at).length }}</span></button><form method="post" action="/logout.php"><input type="hidden" name="_token" :value="csrf()"><button>Cerrar sesión</button></form></div>
    </aside>
    <main class="content"><header class="page-head"><div><span class="eyebrow">Espacio personal</span><h1>{{ tab === 'caso' ? `Caso #${caseId}` : (visibleTabs.find(x => x[0] === tab)?.[1] ?? 'Notificaciones') }}</h1></div><a href="/">Ver sitio público ↗</a></header>
      <div v-if="error" class="alert error">{{ error }}</div><div v-if="notice" class="alert">{{ notice }}</div><div v-if="busy" class="muted">Procesando…</div>
      <template v-if="['inicio','abogados'].includes(tab) && role === 'administrador' && stats"><section v-if="tab === 'inicio'" class="stats"><article><b>{{ stats.usuarios }}</b><span>Usuarios</span></article><article><b>{{ stats.clientes }}</b><span>Clientes</span></article><article><b>{{ stats.abogados }}</b><span>Abogados</span></article><article><b>{{ stats.servicios }}</b><span>Servicios</span></article><article><b>{{ stats.resenas }}</b><span>Reseñas</span></article></section><section class="card"><h2>Gestión de abogados</h2><p v-if="!lawyers.length" class="muted">No hay perfiles de abogado.</p><p v-for="a in lawyers" :key="a.id_abogado" class="row"><span><b>{{ a.nombre }} {{ a.apellido }}</b><small>{{ a.correo }} · {{ a.ciudad }} · Matrícula {{ a.numero_matricula }} · {{ a.estado_aprobacion }} · Cuenta {{ a.estado_usuario }}</small></span><span class="actions"><button class="secondary" @click="verDocumentos(a)">Documentos</button><template v-if="a.estado_aprobacion === 'pendiente'"><button @click="decidirAbogado(a, 'aprobado')">Aprobar</button><button class="secondary" @click="decidirAbogado(a, 'rechazado')">Rechazar</button></template><button class="secondary" @click="cambiarEstadoAbogado(a)">{{ a.estado_usuario === 'activo' ? 'Deshabilitar' : 'Habilitar' }}</button></span></p></section><section v-if="selectedLawyer" class="card"><h2>Documentos de {{ selectedLawyer.nombre }} {{ selectedLawyer.apellido }}</h2><p v-for="doc in documents" :key="doc.id_documento" class="row"><span>{{ doc.tipo_documento }} · {{ doc.nombre_archivo }}<small>{{ doc.estado_revision }} · {{ doc.fecha_subida }}</small></span><span class="actions"><a :href="doc.url" target="_blank" rel="noopener">Abrir</a><button @click="revisarDocumento(doc,'aprobado')">Aprobar</button><button class="secondary" @click="revisarDocumento(doc,'rechazado')">Rechazar</button></span></p><p v-if="!documents.length" class="muted">No hay documentos cargados.</p></section></template>
      <template v-else-if="tab === 'inicio'"><section class="welcome"><div class="welcome-icon">LC</div><div><h2>Bienvenido, {{ user }}</h2><p>{{ role === 'abogado' ? 'Gestiona tus servicios, solicitudes y casos desde este espacio.' : 'Encuentra servicios y mantén tus solicitudes organizadas.' }}</p></div></section><section class="stats"><article><b>{{ requests.length }}</b><span>Solicitudes</span></article><article v-if="role === 'abogado'"><b>{{ services.length }}</b><span>Servicios</span></article><article v-if="role === 'cliente'"><b>{{ requests.filter(r => r.estado === 'aceptada').length }}</b><span>Casos activos</span></article></section><section class="card"><h2>Actividad reciente</h2><p v-if="!requests.length" class="muted">Todavía no hay solicitudes.</p><p v-for="r in requests.slice(0, 5)" :key="r.id_solicitud" class="row"><span>#{{ r.id_solicitud }} · {{ r.servicio }}<small>{{ r.estado }} · {{ r.fecha_solicitud }}</small></span><button v-if="r.estado === 'aceptada'" @click="abrirCaso(r)">Abrir caso</button></p></section></template>
      <template v-else-if="tab === 'servicios' && role === 'cliente'"><p class="muted">Servicios activos de abogados aprobados.</p><section class="cards"><article v-for="s in services" :key="s.id_servicio" class="card"><h2>{{ s.titulo }}</h2><p>{{ s.descripcion }}</p><p class="muted">{{ s.nombre }} {{ s.apellido }} · {{ s.ciudad || 'Bolivia' }}</p><b>{{ s.precio_referencial ? `Desde Bs ${s.precio_referencial}` : 'Precio a convenir' }}</b><button @click="solicitar(s)">Solicitar servicio</button></article><p v-if="!services.length" class="muted">No hay servicios publicados.</p></section></template>
      <template v-else-if="tab === 'servicios' && role === 'abogado'"><section class="card"><h2>Publicar un servicio</h2><form class="form-grid" @submit.prevent="crearServicio"><label>Título<input v-model="profile.titulo" maxlength="150" required></label><label>Precio referencial (Bs)<input v-model="profile.precio_referencial" type="number" min="0" step="0.01"></label><label class="wide">Descripción<textarea v-model="profile.descripcion" maxlength="10000" required></textarea></label><button>Guardar servicio</button></form></section><section class="card"><h2>Mis servicios</h2><p v-for="s in services" :key="s.id_servicio" class="row"><span><b>{{ s.titulo }}</b><small>{{ s.estado }} · {{ s.precio_referencial ? `Bs ${s.precio_referencial}` : 'Precio a convenir' }}</small></span><button class="secondary" @click="actualizarServicio(s)">{{ s.estado === 'activo' ? 'Desactivar' : 'Activar' }}</button></p><p v-if="!services.length" class="muted">Aún no publicaste servicios. La publicación requiere aprobación.</p></section></template>
      <template v-else-if="tab === 'perfil' && role === 'abogado'"><section class="card"><h2>Mi perfil profesional</h2><p>Estado de aprobación: <b>{{ lawyerProfile.estado_aprobacion }}</b></p><form class="form-grid" @submit.prevent="guardarPerfil"><label>Matrícula<input v-model="lawyerProfile.numero_matricula" maxlength="100" required></label><label>Ciudad<input v-model="lawyerProfile.ciudad" maxlength="100" required></label><label>Años de experiencia<input v-model="lawyerProfile.experiencia_anios" type="number" min="0" max="80" required></label><label>Teléfono profesional<input v-model="lawyerProfile.telefono_profesional" maxlength="20"></label><label class="wide">Descripción<textarea v-model="lawyerProfile.descripcion" maxlength="10000"></textarea></label><button>Guardar perfil</button></form></section><section class="card"><h2>Documentación profesional</h2><form class="send" @submit.prevent="subirDocumento"><select id="tipo-documento"><option>Matrícula</option><option>Identidad</option><option>Título profesional</option><option>Otro</option></select><input id="documento-profesional" type="file" accept="application/pdf,image/jpeg,image/png" required><button>Enviar a revisión</button></form><p v-for="doc in documents" :key="doc.id_documento" class="row"><span>{{ doc.tipo_documento }} · {{ doc.nombre_archivo }}<small>{{ doc.estado_revision }} · {{ doc.fecha_subida }}</small></span><a :href="doc.url" target="_blank" rel="noopener">Abrir documento</a></p><p v-if="!documents.length" class="muted">Aún no hay documentos cargados.</p></section></template>
      <template v-else-if="tab === 'solicitudes'"><section class="card"><h2>{{ role === 'abogado' ? 'Solicitudes recibidas' : 'Historial de solicitudes' }}</h2><p v-if="!requests.length" class="muted">No hay solicitudes todavía.</p><article v-for="r in requests" :key="r.id_solicitud" class="request"><div><b>#{{ r.id_solicitud }} · {{ r.servicio }}</b><small>{{ role === 'abogado' ? `Cliente: ${r.cliente}` : `Abogado: ${r.abogado}` }} · {{ r.fecha_solicitud }}</small><p>{{ r.mensaje }}</p><span class="status">{{ r.estado }}</span></div><div class="actions"><template v-if="role === 'abogado' && r.estado === 'pendiente'"><button @click="estadoSolicitud(r.id_solicitud, 'aceptada')">Aceptar</button><button class="secondary" @click="estadoSolicitud(r.id_solicitud, 'rechazada')">Rechazar</button></template><button v-if="role === 'abogado' && r.estado === 'aceptada'" @click="abrirCaso(r)">Gestionar caso</button><button v-if="role === 'cliente' && ['aceptada','finalizada'].includes(r.estado)" @click="abrirCaso(r)">Abrir caso</button><form v-if="role === 'cliente' && r.estado === 'finalizada'" @submit.prevent="json('/api-resenas.php','POST',{id_solicitud:r.id_solicitud,calificacion:Number($event.target.calificacion.value),comentario:$event.target.comentario.value}).then(x=>notice=x.message).catch(e=>error=e.message)"><select name="calificacion"><option v-for="n in 5" :value="n" :key="n">{{ n }} estrellas</option></select><input name="comentario" placeholder="Reseña breve"><button>Enviar reseña</button></form></div></article></section></template>
      <template v-else-if="tab === 'caso'"><button class="back" @click="tab='solicitudes'; clearInterval(poller)">← Volver a solicitudes</button><div class="case-grid"><section class="card"><h2>Chat del caso</h2><div class="messages"><article v-for="m in messages" :key="m.id_mensaje" :class="{ mine: Number(m.id_remitente) > 0 && m.nombre + ' ' + m.apellido === user }"><small>{{ m.nombre }} {{ m.apellido }} · {{ m.fecha_envio }}</small><p>{{ m.contenido }}</p><a v-if="m.tipo === 'imagen'" :href="`/api-casos/${caseId}/mensajes/${m.id_mensaje}/archivo`" target="_blank" rel="noopener">Ver imagen privada</a></article><p v-if="!messages.length" class="muted">Inicia la conversación del caso.</p></div><form @submit.prevent="enviarMensaje" class="send"><input v-model="chat.contenido" placeholder="Escribe un mensaje"><input type="file" accept="image/jpeg,image/png,image/webp" @change="chat.imagen=$event.target.files[0]"><button>Enviar</button></form></section><section class="card"><h2>Precio y pagos</h2><template v-if="role === 'abogado'"><form @submit.prevent="guardarMonto" class="send"><input v-model="chat.monto_acordado" type="number" min="0.01" step="0.01" placeholder="Monto acordado en Bs"><button>Guardar</button></form><form @submit.prevent="subirQr" class="send"><input type="file" accept="image/png,image/jpeg,image/webp" @change="chat.qr=$event.target.files[0]"><button>Subir QR</button></form></template><img v-if="role === 'cliente'" class="qr" :src="`/api-casos/${caseId}/qr`" alt="QR bancario del abogado" @error="$event.target.hidden=true"><p v-if="payments">Acordado: {{ payments.monto_acordado ? `Bs ${payments.monto_acordado}` : 'Pendiente' }}<br>Pagado: Bs {{ payments.pagado }}<br>Saldo: {{ payments.saldo === null ? 'Pendiente de acuerdo' : `Bs ${payments.saldo}` }}</p><form v-if="role === 'cliente'" @submit.prevent="registrarPago" class="form-grid"><label>Monto del adelanto<input v-model="chat.monto" type="number" min="0.01" step="0.01" required></label><label>Comprobante<input type="file" accept="image/png,image/jpeg,image/webp,application/pdf" @change="chat.comprobante=$event.target.files[0]" required></label><label class="wide">Referencia<input v-model="chat.referencia"></label><button>Enviar comprobante</button></form><article v-for="p in payments?.pagos ?? []" :key="p.id_pago" class="row"><span>Bs {{ p.monto }} · {{ p.estado }} <a :href="p.comprobante_url" target="_blank" rel="noopener">Comprobante</a></span><span v-if="role === 'abogado' && p.estado === 'pendiente'" class="actions"><button @click="revisarPago(p,'confirmado')">Confirmar</button><button class="secondary" @click="revisarPago(p,'rechazado')">Rechazar</button></span></article></section></div></template>
      <template v-else-if="tab === 'avisos'"><section class="card"><h2>Notificaciones</h2><p v-if="!notifications.length" class="muted">No hay notificaciones disponibles.</p><p v-for="n in notifications" :key="n.id_notificacion" class="row"><span>{{ n.mensaje }}<small>{{ n.fecha_creacion }}</small></span><span v-if="!n.leido_at" class="status">Nueva</span></p></section></template>
      <section v-if="tab === 'clientes' && role === 'administrador'" class="card"><h2>Gestión de clientes</h2><p v-if="!clients.length" class="muted">No hay clientes.</p><p v-for="client in clients" :key="client.id_usuario" class="row"><span><b>{{ client.nombre }} {{ client.apellido }}</b><small>{{ client.correo }} · {{ client.estado }} · {{ client.fecha_registro }}</small></span><button class="secondary" @click="cambiarUsuario(client)">{{ client.estado === 'activo' ? 'Deshabilitar' : 'Habilitar' }}</button></p></section>
      <section v-if="tab === 'servicios' && role === 'administrador'" class="cards"><article v-for="s in services" :key="s.id_servicio" class="card"><h2>{{ s.titulo }}</h2><p>{{ s.descripcion }}</p><p class="muted">{{ s.nombre }} {{ s.apellido }} · Perfil {{ s.estado_aprobacion }} · Bs {{ s.precio_referencial || 'a convenir' }}</p><span class="status">{{ s.estado }}</span><button class="secondary" @click="cambiarServicioAdmin(s)">{{ s.estado === 'activo' ? 'Desactivar' : 'Activar' }}</button></article><p v-if="!services.length" class="muted">No hay servicios para mostrar.</p></section>
      <section v-if="tab === 'solicitudes' && role === 'administrador'" class="card"><h2>Supervisión de solicitudes</h2><p class="muted">Se muestran datos operativos; las conversaciones privadas no se exponen a administración.</p><p v-for="r in adminRequests" :key="r.id_solicitud" class="row"><span><b>#{{ r.id_solicitud }} · {{ r.servicio }}</b><small>Cliente: {{ r.cliente_nombre }} {{ r.cliente_apellido }} · Abogado: {{ r.abogado_nombre }} {{ r.abogado_apellido }} · {{ r.fecha_solicitud }}</small></span><span class="status">{{ r.estado }}</span></p><p v-if="!adminRequests.length" class="muted">No hay solicitudes.</p></section>
      <section v-if="tab === 'resenas' && role === 'administrador'" class="card"><h2>Moderación de reseñas</h2><p class="muted">Las reseñas ocultas dejan de aparecer en los perfiles públicos. Cada acción queda registrada.</p><p v-for="r in reviews" :key="r.id_resena" class="row"><span><b>{{ r.cliente_nombre }} {{ r.cliente_apellido }} · {{ r.calificacion }}/5</b><small>{{ r.servicio }} · {{ r.fecha_resena }} · {{ r.estado_moderacion }}</small><span v-if="r.comentario">{{ r.comentario }}</span></span><button class="secondary" @click="moderarResena(r)">{{ r.estado_moderacion === 'visible' ? 'Ocultar' : 'Restaurar' }}</button></p><p v-if="!reviews.length" class="muted">No hay reseñas.</p></section>
    </main>
  </div>
</template>

<style scoped>
.panel-shell{min-height:100vh;background:#f3f6f9;color:#172b4d;display:grid;grid-template-columns:245px 1fr;font-family:Arial,sans-serif}.sidebar{background:#172b4d;color:#fff;padding:27px 18px;display:flex;flex-direction:column;min-height:100vh;box-sizing:border-box}.brand{color:white;font-size:22px;font-weight:800;text-decoration:none}.brand span{color:#d5b77b}.identity{padding:22px 12px;border-bottom:1px solid #ffffff25;font-weight:700}.identity small{display:block;color:#d5b77b;text-transform:capitalize;margin-top:5px}.sidebar nav{display:grid;gap:6px;margin-top:18px}.sidebar button{background:transparent;border:0;color:#dbe3ed;text-align:left;padding:12px;border-radius:8px;cursor:pointer;font-size:14px}.sidebar button.active,.sidebar button:hover{background:#ffffff17;color:white}.side-bottom{margin-top:auto;display:grid;gap:8px}.side-bottom form{margin:0}.side-bottom form button{width:100%}.side-bottom span{float:right;background:#d5b77b;color:#172b4d;border-radius:10px;padding:2px 7px}.content{padding:34px;max-width:1300px;width:100%;box-sizing:border-box;margin:0 auto}.page-head{display:flex;justify-content:space-between;align-items:center;margin-bottom:25px}.page-head h1{font-size:30px;margin:8px 0}.page-head a{color:#536a80}.eyebrow{color:#a57b3a;font-size:11px;font-weight:bold;text-transform:uppercase;letter-spacing:1.5px}.stats{display:grid;grid-template-columns:repeat(auto-fit,minmax(140px,1fr));gap:13px;margin-bottom:20px}.stats article,.card,.welcome{background:#fff;border:1px solid #e2e8ef;border-radius:13px;padding:20px;box-shadow:0 4px 17px #172b4d08}.stats b{font-size:27px;display:block}.stats span,.muted{color:#687b8e;font-size:13px}.card{margin-bottom:18px}.card h2{font-size:18px;margin:0 0 15px}.card p{line-height:1.55}.row{display:flex;justify-content:space-between;align-items:center;gap:15px;border-top:1px solid #edf0f3;padding:13px 0;margin:0}.row:first-of-type{border-top:0}.row small,.request small{display:block;color:#687b8e;margin-top:5px}.welcome{display:flex;gap:18px;align-items:center;margin-bottom:19px}.welcome h2{margin:0}.welcome-icon{background:#172b4d;color:#d5b77b;border-radius:12px;padding:14px;font-weight:bold}.welcome p{color:#687b8e;margin-bottom:0}.actions{display:flex;gap:7px;flex-wrap:wrap}button{border:0;background:#172b4d;color:#fff;border-radius:7px;padding:10px 13px;cursor:pointer;font-weight:700}.secondary,.back{background:#edf1f5;color:#344b64}.form-grid{display:grid;grid-template-columns:1fr 1fr;gap:13px}.form-grid label{display:grid;gap:6px;font-size:13px;font-weight:700}.form-grid input,.form-grid textarea,.send input,.request select{box-sizing:border-box;width:100%;padding:10px;border:1px solid #d8e0e8;border-radius:7px;font:inherit}.form-grid textarea{min-height:80px}.form-grid .wide{grid-column:1/-1}.cards{display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:14px}.cards .card{margin:0}.cards button{margin-top:12px}.request{display:flex;justify-content:space-between;gap:18px;border-top:1px solid #edf0f3;padding:17px 0}.request:first-of-type{border-top:0}.request p{color:#536a80}.request form{display:flex;gap:5px;margin-top:8px}.request form input{min-width:120px;border:1px solid #d8e0e8;border-radius:7px;padding:8px}.status{display:inline-block;background:#f3eddf;color:#856736;border-radius:20px;padding:5px 9px;font-size:12px;text-transform:capitalize}.alert{padding:12px;border-radius:8px;margin-bottom:12px;background:#eaf5ec;color:#275b34}.alert.error{background:#fff0ef;color:#9b3229}.case-grid{display:grid;grid-template-columns:minmax(0,1.2fr) minmax(280px,.8fr);gap:17px}.messages{height:350px;overflow:auto;background:#f6f8fa;padding:12px;border-radius:9px}.messages article{background:#fff;border-radius:8px;padding:10px;margin-bottom:9px;max-width:90%}.messages article.mine{margin-left:auto;background:#edf3fa}.messages small{color:#718198}.messages p{margin:7px 0;white-space:pre-wrap}.messages a{color:#254566}.send{display:flex;gap:8px;margin-top:10px}.send input[type=file]{max-width:170px}.qr{max-width:220px;max-height:220px;object-fit:contain;display:block;margin:12px 0}.back{margin-bottom:12px}@media(max-width:850px){.panel-shell{grid-template-columns:1fr}.sidebar{min-height:auto;padding:14px 17px}.sidebar nav{display:flex;overflow:auto;margin:8px 0}.sidebar nav button{white-space:nowrap}.identity{display:none}.side-bottom{display:flex}.side-bottom form{margin-left:auto}.content{padding:20px}.case-grid{grid-template-columns:1fr}}@media(max-width:540px){.form-grid{grid-template-columns:1fr}.form-grid .wide{grid-column:auto}.request{display:block}.request .actions{margin-top:12px}.page-head{align-items:flex-start}.send{flex-wrap:wrap}.send input[type=file]{max-width:100%}}
</style>
