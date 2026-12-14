<script setup>
import { computed, nextTick, onMounted, onUnmounted, reactive, ref, watch } from 'vue';

const props = defineProps({ role: { type: String, required: true }, requests: { type: Array, default: () => [] }, initialLawyerId: { type: [Number, String], default: '' }, initialAppointmentId: { type: [Number, String], default: '' } });
const emit = defineEmits(['agendar-listo', 'abrir-caso', 'sesion-cambiada']);
const appointments = ref([]), lawyers = ref([]), lawyerServices = ref([]);
const appointmentStats = ref(null), adminPage = ref(1), adminLastPage = ref(1);
const selectedLawyer = ref(''), selectedCase = ref(''), selectedService = ref('');
const linkingAppointment = ref(0), selectedLinkCase = ref(''), selectedLinkService = ref('');
const motive = ref(''), loading = ref(false), busy = ref(false), error = ref(''), notice = ref('');
const filters = reactive({ estado: '', q: '', cliente: '', abogado: '' });
let poller, appointmentFocused = false;
const visibleAppointments = computed(() => appointments.value.filter(item => (!filters.estado || item.estado === filters.estado)
    && (!filters.q || `${item.contacto ?? ''} ${item.cliente_nombre ?? ''} ${item.cliente_apellido ?? ''} ${item.abogado_nombre ?? ''} ${item.abogado_apellido ?? ''} ${item.id_cita}`.toLocaleLowerCase('es').includes(filters.q.toLocaleLowerCase('es')))));
const relatedCases = computed(() => props.requests.filter(item => ['pendiente','aceptada'].includes(item.estado) && Number(item.id_abogado) === Number(selectedLawyer.value)));

async function focusRequestedAppointment() {
    if (appointmentFocused || !props.initialAppointmentId) return;
    const targetId = Number(props.initialAppointmentId);
    if (!appointments.value.some(item => Number(item.id_cita) === targetId)) return;
    await nextTick();
    const target = document.getElementById(`cita-${targetId}`);
    if (target) {
        target.scrollIntoView({ behavior: 'smooth', block: 'center' });
        appointmentFocused = true;
    }
}

function formatDate(value) {
    const clean = String(value ?? '').replace(' ', 'T');
    const date = new Date(/(?:Z|[+-]\d\d:\d\d)$/.test(clean) ? clean : `${clean}-04:00`);
    return Number.isNaN(date.getTime()) ? value : new Intl.DateTimeFormat('es-BO', { timeZone: 'America/La_Paz', dateStyle: 'medium', timeStyle: 'short' }).format(date);
}
async function loadAppointments() {
    loading.value = true; error.value = '';
    try {
        if (props.role === 'administrador') {
            const params = new URLSearchParams([...Object.entries(filters).filter(([, value]) => value), ['page', String(adminPage.value)], ['per_page', '20']].filter(([, value]) => value));
            const result = await requestJson(`/api/admin/citas${params.size ? `?${params}` : ''}`);
            appointments.value = result.citas.data;
            appointmentStats.value = result.estadisticas;
            adminPage.value = result.citas.current_page;
            adminLastPage.value = result.citas.last_page;
        } else {
            const result = await requestJson('/api/citas');
            appointments.value = result.citas;
        }
        await focusRequestedAppointment();
    } catch (e) { error.value = e.message; }
    finally { loading.value = false; }
}

async function requestJson(url, method = 'GET', body = null) {
    const headers = { Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content ?? '' };
    const options = { method, headers, credentials: 'same-origin' };
    if (body) { headers['Content-Type'] = 'application/json'; options.body = JSON.stringify(body); }
    let response;
    try { response = await fetch(url, options); }
    catch { throw new Error('No se pudo conectar con el servidor. Comprueba tu conexión e inténtalo de nuevo.'); }
    const data = await response.json().catch(() => ({}));
    if (!response.ok) {
        if ([401, 403].includes(response.status)) {
            try {
                const sessionResponse = await fetch('/api/sesion', { credentials: 'same-origin', headers: { Accept: 'application/json' }, cache: 'no-store' });
                const session = await sessionResponse.json();
                const expectedUserId = Number(document.getElementById('panel-app')?.dataset.userId ?? 0);
                const actualUserId = Number(session.usuario?.id_usuario ?? 0);
                if (!sessionResponse.ok || !session.autenticado || actualUserId !== expectedUserId) {
                    const message = 'Esta pestaña está usando otra sesión. Abre las cuentas de cliente y abogado en navegadores distintos o en una ventana privada.';
                    emit('sesion-cambiada', message);
                    throw new Error(message);
                }
            } catch (sessionError) {
                if (sessionError instanceof Error && sessionError.message.startsWith('Esta pestaña')) throw sessionError;
            }
        }
        if (response.status === 419) throw new Error('La sesión de seguridad venció. Recarga la página para continuar.');
        throw new Error(data.message || 'No se pudo completar la operación.');
    }
    return data;
}

async function loadDirectory() {
    try {
        const response = await fetch('/api/abogados', { headers: { Accept: 'application/json' }, cache: 'no-store' });
        const data = await response.json();
        if (!response.ok) throw new Error(data.error || 'No se pudo cargar los abogados aprobados.');
        lawyers.value = data.abogados ?? [];
    } catch (e) { error.value = e.message; }
}

async function loadLawyerServices(lawyerId) {
    lawyerServices.value = [];
    if (!lawyerId) return;
    try {
        const result = await requestJson(`/api/abogados/${lawyerId}`);
        lawyerServices.value = result.abogado?.servicios ?? [];
    } catch (e) { error.value = e.message; }
}

async function book() {
    error.value = ''; notice.value = '';
    if (!selectedLawyer.value || motive.value.trim().length < 5) { error.value = 'Selecciona un abogado e indica el motivo de consulta.'; return; }
    if (!selectedCase.value && !selectedService.value) { error.value = 'Vincula un caso activo o selecciona un servicio para habilitar el chat y los pagos.'; return; }
    busy.value = true;
    try {
        const payload = { motivo: motive.value.trim() };
        if (selectedCase.value) payload.id_solicitud = Number(selectedCase.value);
        else payload.id_servicio = Number(selectedService.value);
        const result = await requestJson(`/api/abogados/${selectedLawyer.value}/citas`, 'POST', payload);
        notice.value = result.message; motive.value = ''; selectedCase.value = ''; selectedService.value = '';
        await loadAppointments(); emit('agendar-listo');
    } catch (e) { error.value = e.message; }
    finally { busy.value = false; }
}

async function action(appointment, accion, extra = {}) {
    error.value = ''; notice.value = '';
    try {
        const result = await requestJson(`/api/citas/${appointment.id_cita}`, 'PATCH', { accion, ...extra });
        notice.value = result.message; await loadAppointments(); emit('agendar-listo');
    } catch (e) { error.value = e.message; }
}
function casesForAppointment(appointment) {
    return props.requests.filter(item => ['pendiente', 'aceptada'].includes(item.estado)
        && Number(item.id_cliente) === Number(appointment.id_cliente)
        && Number(item.id_abogado) === Number(appointment.id_abogado));
}
async function prepararChat(appointment) {
    error.value = ''; notice.value = '';
    if (appointment.id_solicitud) {
        busy.value = true;
        try {
            const result = await requestJson(`/api/citas/${appointment.id_cita}/caso`, 'PATCH', { id_solicitud: Number(appointment.id_solicitud) });
            notice.value = result.message;
            await loadAppointments(); emit('agendar-listo'); emit('abrir-caso', Number(result.id_solicitud));
        } catch (e) { error.value = e.message; }
        finally { busy.value = false; }
        return;
    }
    linkingAppointment.value = Number(appointment.id_cita);
    selectedLinkCase.value = ''; selectedLinkService.value = '';
    await loadLawyerServices(appointment.id_abogado);
}
async function vincularChat(appointment) {
    if (!selectedLinkCase.value && !selectedLinkService.value) { error.value = 'Selecciona un caso o un servicio para abrir el chat.'; return; }
    error.value = ''; notice.value = '';
    try {
        const payload = selectedLinkCase.value
            ? { id_solicitud: Number(selectedLinkCase.value) }
            : { id_servicio: Number(selectedLinkService.value) };
        const result = await requestJson(`/api/citas/${appointment.id_cita}/caso`, 'PATCH', payload);
        notice.value = result.message;
        linkingAppointment.value = 0;
        await loadAppointments(); emit('agendar-listo'); emit('abrir-caso', Number(result.id_solicitud));
    } catch (e) { error.value = e.message; }
}
function reject(appointment) {
    const motivo = window.prompt('Indica el motivo del rechazo:');
    if (motivo?.trim()) action(appointment, 'rechazar', { motivo: motivo.trim() });
}
function cancel(appointment) {
    const motivo = window.prompt(props.role === 'abogado' ? 'Indica el motivo de cancelación para avisar al cliente:' : 'Motivo de la cancelación (opcional):') ?? '';
    if (props.role === 'abogado' && !motivo.trim()) return;
    action(appointment, 'cancelar', { motivo });
}
function adminCancel(appointment) {
    const motivo = window.prompt('Motivo administrativo para cancelar esta cita:');
    if (!motivo?.trim()) return;
    requestJson(`/api/admin/citas/${appointment.id_cita}`, 'PATCH', { motivo: motivo.trim() }).then(async result => { notice.value = result.message; await loadAppointments(); }).catch(e => { error.value = e.message; });
}
function refreshFromCall() { loadAppointments(); }
function changeAdminPage(delta) { adminPage.value = Math.min(adminLastPage.value, Math.max(1, adminPage.value + delta)); loadAppointments(); }
watch(() => props.initialLawyerId, value => { if (value) selectedLawyer.value = String(value); });
watch(selectedLawyer, async value => {
    selectedCase.value = ''; selectedService.value = '';
    await loadLawyerServices(value);
});
watch(filters, () => { adminPage.value = 1; loadAppointments(); }, { deep: true });
onMounted(async () => {
    await loadAppointments();
    if (props.role === 'cliente') { await loadDirectory(); if (props.initialLawyerId) selectedLawyer.value = String(props.initialLawyerId); }
    window.addEventListener('citas:actualizar', refreshFromCall);
    poller = setInterval(loadAppointments, 20000);
});
onUnmounted(() => { clearInterval(poller); window.removeEventListener('citas:actualizar', refreshFromCall); });
</script>

<template>
  <section class="appointments-panel">
    <div v-if="error" class="alert error">{{ error }} <button class="secondary" @click="loadAppointments">Reintentar</button></div>
    <p v-if="notice" class="notice">{{ notice }}</p>

    <template v-if="role === 'cliente'">
      <article class="card appointment-booking">
        <h2>Solicitar una cita</h2><p class="muted">Vincula un caso activo o selecciona un servicio. Cuando el abogado confirme, tendrás un botón para abrir el chat, las llamadas y los pagos QR.</p>
        <form class="appointment-form" @submit.prevent="book">
          <label>Abogado<select v-model="selectedLawyer" required><option value="">Selecciona un profesional</option><option v-for="lawyer in lawyers" :key="lawyer.id_abogado" :value="String(lawyer.id_abogado)">{{ lawyer.nombre }} · {{ lawyer.ciudad }}</option></select></label>
          <label v-if="relatedCases.length">Vincular con un caso activo<select v-model="selectedCase"><option value="">Crear solicitud desde un servicio</option><option v-for="request in relatedCases" :key="request.id_solicitud" :value="String(request.id_solicitud)">Caso #{{ request.id_solicitud }} · {{ request.servicio }} · {{ request.estado }}</option></select></label>
          <label v-if="!selectedCase">Servicio<select v-model="selectedService" :required="!selectedCase" :disabled="!lawyerServices.length"><option value="">Selecciona un servicio</option><option v-for="service in lawyerServices" :key="service.id_servicio" :value="String(service.id_servicio)">{{ service.titulo }}<template v-if="service.precio_referencial"> · Bs {{ service.precio_referencial }}</template></option></select><small v-if="selectedLawyer && !lawyerServices.length">Este abogado no tiene servicios activos disponibles.</small></label>
          <label class="wide">Motivo de consulta<textarea v-model="motive" rows="3" minlength="5" maxlength="3000" required></textarea></label>
          <button :disabled="busy">{{ busy ? 'Enviando…' : 'Solicitar cita' }}</button>
        </form>
      </article>
    </template>

    <article class="card">
      <div class="section-heading"><div><h2>{{ role === 'administrador' ? 'Agenda de citas' : 'Mis citas' }}</h2><p class="muted" v-if="role === 'administrador'">Vista administrativa con datos, motivos, participantes y marcas de tiempo.</p></div><span class="status">{{ visibleAppointments.length }} citas</span></div>
      <section v-if="role === 'administrador' && appointmentStats" class="appointment-stat-grid"><article v-for="(count,status) in appointmentStats" :key="status"><b>{{ count }}</b><span>{{ status === 'total' ? 'Total' : status }}</span></article></section>
      <form v-if="role === 'administrador'" class="appointment-filters" @submit.prevent><input v-model="filters.q" placeholder="Número o participante"><input v-model="filters.cliente" placeholder="Filtrar cliente"><input v-model="filters.abogado" placeholder="Filtrar abogado"><select v-model="filters.estado"><option value="">Todos los estados</option><option value="pendiente">Pendientes</option><option value="confirmada">Confirmadas</option><option value="rechazada">Rechazadas</option><option value="cancelada">Canceladas</option><option value="realizada">Realizadas</option></select></form>
      <p v-if="loading" class="muted">Cargando agenda…</p><p v-else-if="!visibleAppointments.length" class="muted">No hay citas con estos filtros.</p>
      <article v-for="appointment in visibleAppointments" :id="`cita-${appointment.id_cita}`" :key="appointment.id_cita" class="appointment-row" :class="{ 'appointment-target': Number(props.initialAppointmentId) === Number(appointment.id_cita) }">
        <div class="appointment-summary"><div><b>Consulta #{{ appointment.id_cita }} · {{ role === 'administrador' ? `${appointment.cliente_nombre || 'Cliente no disponible'} ${appointment.cliente_apellido || ''} ↔ ${appointment.abogado_nombre || 'Abogado no disponible'} ${appointment.abogado_apellido || ''}` : appointment.contacto }}</b><small>Solicitud enviada: {{ formatDate(appointment.created_at) }}</small><p v-if="role !== 'administrador'">{{ appointment.motivo }}</p><small v-if="appointment.id_solicitud">Vinculada al caso #{{ appointment.id_solicitud }}</small><small v-if="role === 'administrador'">Último cambio registrado: {{ appointment.updated_at }}</small></div><span class="status">{{ appointment.estado }}</span></div>
        <div v-if="appointment.llamadas?.length" class="appointment-calls"><small v-for="call in appointment.llamadas" :key="call.id_llamada">{{ call.medio === 'video' ? 'Videollamada' : 'Llamada de voz' }} {{ call.estado }} · {{ formatDate(call.iniciada_at) }}<template v-if="call.duracion_segundos"> · {{ Math.floor(call.duracion_segundos/60) }} min</template></small></div>
        <div v-if="role === 'abogado' && appointment.estado === 'pendiente'" class="appointment-actions"><button @click="action(appointment,'confirmar')">Confirmar consulta</button><button class="secondary" @click="reject(appointment)">Rechazar</button></div>
        <div v-if="role !== 'administrador' && appointment.estado === 'confirmada'" class="appointment-actions"><button :disabled="busy" @click="prepararChat(appointment)">{{ appointment.id_solicitud ? 'Abrir chat, llamadas y pagos QR' : 'Conectar cita al chat y los pagos' }}</button><button v-if="role === 'abogado'" class="secondary" @click="action(appointment,'realizada')">Marcar realizada</button></div>
        <form v-if="role !== 'administrador' && linkingAppointment === Number(appointment.id_cita)" class="appointment-link-form" @submit.prevent="vincularChat(appointment)"><label v-if="casesForAppointment(appointment).length">Caso activo<select v-model="selectedLinkCase"><option value="">Crear caso desde un servicio</option><option v-for="item in casesForAppointment(appointment)" :key="item.id_solicitud" :value="String(item.id_solicitud)">Caso #{{ item.id_solicitud }} · {{ item.servicio }} · {{ item.estado }}</option></select></label><label v-if="!selectedLinkCase">Servicio para abrir el chat<select v-model="selectedLinkService" :required="!selectedLinkCase" :disabled="!lawyerServices.length"><option value="">Selecciona un servicio</option><option v-for="service in lawyerServices" :key="service.id_servicio" :value="String(service.id_servicio)">{{ service.titulo }}</option></select></label><button :disabled="busy">{{ busy ? 'Vinculando…' : 'Abrir chat y pagos QR' }}</button><button type="button" class="secondary" @click="linkingAppointment=0">Cancelar</button></form>
        <div v-if="role === 'abogado' && ['pendiente','confirmada','propuesta'].includes(appointment.estado)" class="appointment-actions"><button class="secondary" @click="cancel(appointment)">Cancelar cita</button></div>
        <div v-if="role === 'cliente' && appointment.estado === 'confirmada'" class="appointment-actions"><button class="secondary" @click="cancel(appointment)">Cancelar cita</button></div>
        <div v-if="role === 'cliente' && ['pendiente','propuesta'].includes(appointment.estado)" class="appointment-actions"><button class="secondary" @click="cancel(appointment)">Cancelar solicitud</button></div>
        <div v-if="role === 'administrador' && ['pendiente','confirmada','propuesta'].includes(appointment.estado)" class="appointment-actions"><button class="secondary" @click="adminCancel(appointment)">Cancelar cita</button></div>
      </article>
      <nav v-if="role === 'administrador' && adminLastPage > 1" class="appointment-pagination" aria-label="Paginación de citas"><button class="secondary" :disabled="adminPage <= 1" @click="changeAdminPage(-1)">Anterior</button><span>Página {{ adminPage }} de {{ adminLastPage }}</span><button class="secondary" :disabled="adminPage >= adminLastPage" @click="changeAdminPage(1)">Siguiente</button></nav>
    </article>
  </section>
</template>

<style scoped>
.appointments-panel{display:grid;gap:16px}.appointment-form{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:13px}.appointment-form label,.appointment-filters label{display:grid;gap:6px;font-size:13px;font-weight:700}.appointment-form input,.appointment-form select,.appointment-form textarea,.appointment-filters input,.appointment-filters select{box-sizing:border-box;width:100%;min-width:0;padding:10px;border:1px solid #d8e0e8;border-radius:7px;font:inherit}.appointment-form .wide{grid-column:1/-1}.appointment-form small{font-weight:400;color:#687b8e}.field-error{color:#9b3229!important}.section-heading{display:flex;justify-content:space-between;align-items:flex-start;gap:12px;flex-wrap:wrap}.section-heading h2{margin:0 0 5px}.appointment-filters{display:grid;grid-template-columns:repeat(6,minmax(0,1fr));gap:8px;margin:14px 0}.appointment-filters input:first-child{grid-column:span 2}.appointment-stat-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(110px,1fr));gap:8px;margin:14px 0}.appointment-stat-grid article{background:#f6f8fa;border:1px solid #e2e8ef;border-radius:9px;padding:10px;min-width:0}.appointment-stat-grid b,.appointment-stat-grid span{display:block}.appointment-stat-grid span{font-size:12px;color:#687b8e;text-transform:capitalize}.appointment-pagination{display:flex;justify-content:center;align-items:center;gap:12px;margin-top:16px}.appointment-row{border-top:1px solid #edf0f3;padding:14px 0;display:grid;gap:10px;min-width:0}.appointment-summary{display:flex;justify-content:space-between;gap:12px;align-items:flex-start}.appointment-summary small{display:block;color:#687b8e;margin-top:5px}.appointment-summary p{margin:8px 0;overflow-wrap:anywhere}.appointment-actions{display:flex;flex-wrap:wrap;gap:8px}.appointment-calls{display:grid;gap:4px;color:#687b8e}.notice{padding:12px;background:#edf7ee;color:#275b34;border-radius:8px}@media(max-width:720px){.appointment-form,.appointment-filters{grid-template-columns:1fr 1fr}.appointment-filters input:first-child{grid-column:1/-1}.appointment-actions>*{flex:1}}@media(max-width:420px){.appointment-form,.appointment-filters,.appointment-proposal{grid-template-columns:1fr}.appointment-form .wide{grid-column:auto}.appointment-actions{display:grid;grid-template-columns:1fr}.appointment-summary{align-items:flex-start;flex-wrap:wrap}.appointment-pagination{justify-content:space-between}}
.appointment-link-form{display:flex;align-items:end;flex-wrap:wrap;gap:8px;padding:12px;background:#f7f8fa;border:1px solid #e2e8ef;border-radius:8px}.appointment-link-form label{display:grid;gap:6px;min-width:min(260px,100%);flex:1;font-size:13px;font-weight:700}.appointment-link-form select{box-sizing:border-box;width:100%;padding:10px;border:1px solid #d8e0e8;border-radius:7px;font:inherit}
</style>
