<script setup>
import { computed, nextTick, onMounted, onUnmounted, reactive, ref, watch } from 'vue';

const props = defineProps({ role: { type: String, required: true }, requests: { type: Array, default: () => [] }, initialLawyerId: { type: [Number, String], default: '' }, initialAppointmentId: { type: [Number, String], default: '' } });
const emit = defineEmits(['llamar', 'llamar-video', 'agendar-listo', 'sesion-cambiada']);
const appointments = ref([]), lawyers = ref([]), availability = ref([]), slots = ref([]), weekly = ref([]);
const appointmentStats = ref(null), adminPage = ref(1), adminLastPage = ref(1);
const selectedLawyer = ref(''), selectedDate = ref(''), selectedTime = ref(''), selectedCase = ref('');
const motive = ref(''), availabilityError = ref(''), availabilityLoading = ref(false), loading = ref(false), busy = ref(false), error = ref(''), notice = ref('');
const filters = reactive({ estado: '', q: '', cliente: '', abogado: '', desde: '', hasta: '' });
const proposing = ref(0), proposal = reactive({ fecha: '', hora: '' });
const selectedSlot = computed(() => slots.value.find(slot => slot.hora === selectedTime.value) ?? null);
let poller, appointmentFocused = false;
const days = [{id:1,label:'Lunes'},{id:2,label:'Martes'},{id:3,label:'Miércoles'},{id:4,label:'Jueves'},{id:5,label:'Viernes'},{id:6,label:'Sábado'},{id:7,label:'Domingo'}];
const dayNames = Object.fromEntries(days.map(day => [day.id, day.label]));
const today = () => new Intl.DateTimeFormat('en-CA', { timeZone: 'America/La_Paz', year: 'numeric', month: '2-digit', day: '2-digit' }).format(new Date());
const visibleAppointments = computed(() => appointments.value.filter(item => (!filters.estado || item.estado === filters.estado)
    && (!filters.q || `${item.contacto ?? ''} ${item.cliente_nombre ?? ''} ${item.cliente_apellido ?? ''} ${item.abogado_nombre ?? ''} ${item.abogado_apellido ?? ''} ${item.id_cita}`.toLocaleLowerCase('es').includes(filters.q.toLocaleLowerCase('es')))
    && (!filters.desde || item.fecha_hora_inicio.slice(0,10) >= filters.desde)
    && (!filters.hasta || item.fecha_hora_inicio.slice(0,10) <= filters.hasta)));
const relatedCases = computed(() => props.requests.filter(item => ['aceptada','finalizada'].includes(item.estado) && Number(item.id_abogado) === Number(selectedLawyer.value)));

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

function parseLocal(value) {
    const clean = String(value ?? '').replace(' ', 'T');
    return new Date(/(?:Z|[+-]\d\d:\d\d)$/.test(clean) ? clean : `${clean}-04:00`);
}
function formatDate(value) {
    const date = parseLocal(value);
    return Number.isNaN(date.getTime()) ? value : new Intl.DateTimeFormat('es-BO', { timeZone: 'America/La_Paz', dateStyle: 'medium', timeStyle: 'short' }).format(date);
}
function localDate(value) { return String(value ?? '').slice(0,10); }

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

async function loadSlots() {
    if (!selectedLawyer.value || !selectedDate.value) { slots.value = []; return; }
    availabilityLoading.value = true; availabilityError.value = ''; selectedTime.value = '';
    try {
        const result = await requestJson(`/api/abogados/${selectedLawyer.value}/citas/disponibilidad?fecha=${encodeURIComponent(selectedDate.value)}`);
        slots.value = result.horarios;
    } catch (e) { availabilityError.value = e.message; slots.value = []; }
    finally { availabilityLoading.value = false; }
}

async function book() {
    error.value = ''; notice.value = '';
    if (!selectedLawyer.value || !selectedTime.value || motive.value.trim().length < 5) { error.value = 'Selecciona abogado, horario y motivo de consulta.'; return; }
    busy.value = true;
    try {
        const payload = { fecha: selectedDate.value, hora: selectedTime.value, duracion_minutos: selectedSlot.value?.duracion_minutos ?? 60, motivo: motive.value.trim() };
        if (selectedCase.value) payload.id_solicitud = Number(selectedCase.value);
        const result = await requestJson(`/api/abogados/${selectedLawyer.value}/citas`, 'POST', payload);
        notice.value = result.message; motive.value = ''; selectedTime.value = ''; selectedCase.value = '';
        await Promise.all([loadAppointments(), loadSlots()]); emit('agendar-listo');
    } catch (e) { error.value = e.message; await loadSlots(); }
    finally { busy.value = false; }
}

async function loadWeeklyAvailability() {
    try {
        const result = await requestJson('/api/abogado/disponibilidad');
        weekly.value = result.disponibilidad.map(item => ({ dia_semana: Number(item.dia_semana), hora_inicio: String(item.hora_inicio).slice(0,5), hora_fin: String(item.hora_fin).slice(0,5), duracion_minutos: Number(item.duracion_minutos ?? 60) }));
    } catch (e) { error.value = e.message; }
}
function addWindow() { weekly.value.push({ dia_semana: 1, hora_inicio: '09:00', hora_fin: '17:00', duracion_minutos: 60 }); }
function removeWindow(index) { weekly.value.splice(index, 1); }
async function saveAvailability() {
    busy.value = true; error.value = ''; notice.value = '';
    try { const result = await requestJson('/api/abogado/disponibilidad', 'PUT', { disponibilidad: weekly.value }); notice.value = result.message; await loadAppointments(); }
    catch (e) { error.value = e.message; }
    finally { busy.value = false; }
}

async function action(appointment, accion, extra = {}) {
    error.value = ''; notice.value = '';
    try {
        const result = await requestJson(`/api/citas/${appointment.id_cita}`, 'PATCH', { accion, ...extra });
        notice.value = result.message; proposing.value = 0; await loadAppointments();
    } catch (e) { error.value = e.message; }
}
function reject(appointment) {
    const motivo = window.prompt('Indica el motivo del rechazo:');
    if (motivo?.trim()) action(appointment, 'rechazar', { motivo: motivo.trim() });
}
function propose(appointment) {
    if (!proposal.fecha || !proposal.hora) { error.value = 'Selecciona la nueva fecha y hora.'; return; }
    action(appointment, 'proponer', { fecha: proposal.fecha, hora: proposal.hora });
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
function startCall(appointment) { emit('llamar', appointment); }
function startVideoCall(appointment) { emit('llamar-video', appointment); }
function refreshFromCall() { loadAppointments(); }
function changeAdminPage(delta) { adminPage.value = Math.min(adminLastPage.value, Math.max(1, adminPage.value + delta)); loadAppointments(); }
watch(() => props.initialLawyerId, async value => { if (value) { selectedLawyer.value = String(value); await loadSlots(); } });
watch([selectedLawyer, selectedDate], loadSlots);
watch(filters, () => { adminPage.value = 1; loadAppointments(); }, { deep: true });
onMounted(async () => {
    selectedDate.value = today();
    await loadAppointments();
    if (props.role === 'cliente') { await loadDirectory(); if (props.initialLawyerId) selectedLawyer.value = String(props.initialLawyerId); }
    if (props.role === 'abogado') await loadWeeklyAvailability();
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
        <h2>Solicitar una cita</h2><p class="muted">La duración depende del horario definido por el abogado. Los horarios se muestran en hora de Bolivia (UTC−4).</p>
        <form class="appointment-form" @submit.prevent="book">
          <label>Abogado<select v-model="selectedLawyer" required><option value="">Selecciona un profesional</option><option v-for="lawyer in lawyers" :key="lawyer.id_abogado" :value="String(lawyer.id_abogado)">{{ lawyer.nombre }} · {{ lawyer.ciudad }}</option></select></label>
          <label>Fecha<input v-model="selectedDate" type="date" :min="today()" required></label>
          <label>Horario<select v-model="selectedTime" :disabled="!slots.length" required><option value="">Selecciona una hora</option><option v-for="slot in slots" :key="`${slot.hora}-${slot.duracion_minutos}`" :value="slot.hora">{{ slot.hora }}–{{ slot.fin }} · {{ slot.duracion_minutos }} min</option></select><small v-if="availabilityLoading">Consultando disponibilidad…</small><small v-else-if="availabilityError" class="field-error">{{ availabilityError }}</small><small v-else-if="selectedLawyer && !slots.length">No hay horarios disponibles para esta fecha.</small></label>
          <label v-if="relatedCases.length">Vincular con un caso existente<select v-model="selectedCase"><option value="">Sin vincular a un caso</option><option v-for="request in relatedCases" :key="request.id_solicitud" :value="String(request.id_solicitud)">Caso #{{ request.id_solicitud }} · {{ request.servicio }}</option></select></label>
          <label class="wide">Motivo de consulta<textarea v-model="motive" rows="3" minlength="5" maxlength="3000" required></textarea></label>
          <button :disabled="busy">{{ busy ? 'Enviando…' : 'Solicitar cita' }}</button>
        </form>
      </article>
    </template>

    <template v-if="role === 'abogado'">
      <article class="card">
        <div class="section-heading"><div><h2>Mi disponibilidad</h2><p class="muted">Configura días, horarios y duración de las citas. Zona horaria: Bolivia (UTC−4).</p></div><button class="secondary" type="button" @click="addWindow">Agregar horario</button></div>
        <div v-if="!weekly.length" class="muted">Aún no configuraste horarios.</div>
        <div v-for="(window, index) in weekly" :key="index" class="availability-row"><label>Día<select v-model.number="window.dia_semana"><option v-for="day in days" :key="day.id" :value="day.id">{{ day.label }}</option></select></label><label>Desde<input v-model="window.hora_inicio" type="time" required></label><label>Hasta<input v-model="window.hora_fin" type="time" required></label><label>Duración<select v-model.number="window.duracion_minutos"><option v-for="minutes in [15,30,45,60,90,120,180,240]" :key="minutes" :value="minutes">{{ minutes }} minutos</option></select></label><button class="secondary" type="button" aria-label="Quitar horario" @click="removeWindow(index)">Quitar</button></div>
        <button :disabled="busy" @click="saveAvailability">{{ busy ? 'Guardando…' : 'Guardar disponibilidad' }}</button>
      </article>
    </template>

    <article class="card">
      <div class="section-heading"><div><h2>{{ role === 'administrador' ? 'Agenda de citas' : 'Mis citas' }}</h2><p class="muted" v-if="role === 'administrador'">Vista administrativa con datos, motivos, participantes y marcas de tiempo.</p></div><span class="status">{{ visibleAppointments.length }} citas</span></div>
      <section v-if="role === 'administrador' && appointmentStats" class="appointment-stat-grid"><article v-for="(count,status) in appointmentStats" :key="status"><b>{{ count }}</b><span>{{ status === 'total' ? 'Total' : status }}</span></article></section>
      <form v-if="role === 'administrador'" class="appointment-filters" @submit.prevent><input v-model="filters.q" placeholder="Número o participante"><input v-model="filters.cliente" placeholder="Filtrar cliente"><input v-model="filters.abogado" placeholder="Filtrar abogado"><select v-model="filters.estado"><option value="">Todos los estados</option><option value="pendiente">Pendientes</option><option value="confirmada">Confirmadas</option><option value="propuesta">Con nueva propuesta</option><option value="rechazada">Rechazadas</option><option value="cancelada">Canceladas</option><option value="realizada">Realizadas</option></select><label>Desde<input v-model="filters.desde" type="date"></label><label>Hasta<input v-model="filters.hasta" type="date"></label></form>
      <p v-if="loading" class="muted">Cargando agenda…</p><p v-else-if="!visibleAppointments.length" class="muted">No hay citas con estos filtros.</p>
      <article v-for="appointment in visibleAppointments" :id="`cita-${appointment.id_cita}`" :key="appointment.id_cita" class="appointment-row" :class="{ 'appointment-target': Number(props.initialAppointmentId) === Number(appointment.id_cita) }">
        <div class="appointment-summary"><div><b>Cita #{{ appointment.id_cita }} · {{ role === 'administrador' ? `${appointment.cliente_nombre || 'Cliente no disponible'} ${appointment.cliente_apellido || ''} ↔ ${appointment.abogado_nombre || 'Abogado no disponible'} ${appointment.abogado_apellido || ''}` : appointment.contacto }}</b><small>{{ formatDate(appointment.fecha_hora_inicio) }} · {{ dayNames[new Date(`${localDate(appointment.fecha_hora_inicio)}T12:00:00-04:00`).getUTCDay() || 7] }}</small><p v-if="role !== 'administrador'">{{ appointment.motivo }}</p><small v-if="appointment.id_solicitud">Vinculada al caso #{{ appointment.id_solicitud }}</small><small v-if="appointment.fecha_propuesta_inicio">Horario propuesto: {{ formatDate(appointment.fecha_propuesta_inicio) }}</small><small v-if="appointment.motivo_respuesta">Respuesta: {{ appointment.motivo_respuesta }}</small><small v-if="role === 'administrador'">Creada: {{ appointment.created_at }} · Último cambio registrado: {{ appointment.updated_at }}</small></div><span class="status">{{ appointment.estado }}</span></div>
        <div v-if="appointment.llamadas?.length" class="appointment-calls"><small v-for="call in appointment.llamadas" :key="call.id_llamada">{{ call.medio === 'video' ? 'Videollamada' : 'Llamada de voz' }} {{ call.estado }} · {{ formatDate(call.iniciada_at) }}<template v-if="call.duracion_segundos"> · {{ Math.floor(call.duracion_segundos/60) }} min</template></small></div>
        <div v-if="role === 'abogado' && appointment.estado === 'pendiente'" class="appointment-actions"><button @click="action(appointment,'confirmar')">Confirmar</button><button class="secondary" @click="reject(appointment)">Rechazar</button><button class="secondary" @click="proposing = proposing === appointment.id_cita ? 0 : appointment.id_cita">Proponer otro horario</button></div>
        <div v-if="role === 'abogado' && appointment.estado === 'confirmada'" class="appointment-actions"><button v-if="parseLocal(appointment.fecha_hora_inicio) <= new Date()" @click="action(appointment,'realizada')">Marcar realizada</button><button @click="startCall(appointment)">☎ Voz</button><button class="secondary" @click="startVideoCall(appointment)">▣ Video</button><button class="secondary" @click="proposing = proposing === appointment.id_cita ? 0 : appointment.id_cita">Proponer nuevo horario</button></div>
        <div v-if="role === 'abogado' && ['pendiente','confirmada','propuesta'].includes(appointment.estado)" class="appointment-actions"><button class="secondary" @click="cancel(appointment)">Cancelar cita</button></div>
        <div v-if="role === 'cliente' && appointment.estado === 'confirmada'" class="appointment-actions"><button @click="startCall(appointment)">☎ Llamar al abogado</button><button class="secondary" @click="startVideoCall(appointment)">▣ Videollamada</button><button class="secondary" @click="cancel(appointment)">Cancelar cita</button></div>
        <div v-if="role === 'cliente' && appointment.estado === 'pendiente'" class="appointment-actions"><button class="secondary" @click="cancel(appointment)">Cancelar solicitud</button></div>
        <div v-if="role === 'cliente' && appointment.estado === 'propuesta'" class="appointment-actions"><span>Propuesta: {{ formatDate(appointment.fecha_propuesta_inicio) }}</span><button @click="action(appointment,'aceptar_propuesta')">Aceptar horario propuesto</button><button class="secondary" @click="action(appointment,'rechazar_propuesta')">No aceptar y cancelar</button></div>
        <div v-if="role === 'administrador' && ['pendiente','confirmada','propuesta'].includes(appointment.estado)" class="appointment-actions"><button class="secondary" @click="adminCancel(appointment)">Cancelar cita</button></div>
        <form v-if="role === 'abogado' && proposing === appointment.id_cita" class="appointment-proposal" @submit.prevent="propose(appointment)"><label>Nueva fecha<input v-model="proposal.fecha" type="date" :min="today()" required></label><label>Nueva hora<input v-model="proposal.hora" type="time" step="3600" required></label><button>Enviar propuesta</button></form>
      </article>
      <nav v-if="role === 'administrador' && adminLastPage > 1" class="appointment-pagination" aria-label="Paginación de citas"><button class="secondary" :disabled="adminPage <= 1" @click="changeAdminPage(-1)">Anterior</button><span>Página {{ adminPage }} de {{ adminLastPage }}</span><button class="secondary" :disabled="adminPage >= adminLastPage" @click="changeAdminPage(1)">Siguiente</button></nav>
    </article>
  </section>
</template>

<style scoped>
.appointments-panel{display:grid;gap:16px}.appointment-form{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:13px}.appointment-form label,.availability-row label,.appointment-proposal label,.appointment-filters label{display:grid;gap:6px;font-size:13px;font-weight:700}.appointment-form input,.appointment-form select,.appointment-form textarea,.availability-row input,.availability-row select,.appointment-proposal input,.appointment-filters input,.appointment-filters select{box-sizing:border-box;width:100%;min-width:0;padding:10px;border:1px solid #d8e0e8;border-radius:7px;font:inherit}.appointment-form .wide{grid-column:1/-1}.appointment-form small{font-weight:400;color:#687b8e}.field-error{color:#9b3229!important}.section-heading{display:flex;justify-content:space-between;align-items:flex-start;gap:12px;flex-wrap:wrap}.section-heading h2{margin:0 0 5px}.availability-row{display:grid;grid-template-columns:1fr 1fr 1fr 1fr auto;gap:9px;align-items:end;padding:10px 0;border-top:1px solid #edf0f3}.appointment-filters{display:grid;grid-template-columns:repeat(6,minmax(0,1fr));gap:8px;margin:14px 0}.appointment-filters input:first-child{grid-column:span 2}.appointment-stat-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(110px,1fr));gap:8px;margin:14px 0}.appointment-stat-grid article{background:#f6f8fa;border:1px solid #e2e8ef;border-radius:9px;padding:10px;min-width:0}.appointment-stat-grid b,.appointment-stat-grid span{display:block}.appointment-stat-grid span{font-size:12px;color:#687b8e;text-transform:capitalize}.appointment-pagination{display:flex;justify-content:center;align-items:center;gap:12px;margin-top:16px}.appointment-row{border-top:1px solid #edf0f3;padding:14px 0;display:grid;gap:10px;min-width:0}.appointment-summary{display:flex;justify-content:space-between;gap:12px;align-items:flex-start}.appointment-summary small{display:block;color:#687b8e;margin-top:5px}.appointment-summary p{margin:8px 0;overflow-wrap:anywhere}.appointment-actions{display:flex;flex-wrap:wrap;gap:8px}.appointment-proposal{display:grid;grid-template-columns:1fr 1fr auto;gap:8px;align-items:end}.appointment-calls{display:grid;gap:4px;color:#687b8e}.notice{padding:12px;background:#edf7ee;color:#275b34;border-radius:8px}@media(max-width:720px){.appointment-form,.appointment-filters{grid-template-columns:1fr 1fr}.appointment-filters input:first-child{grid-column:1/-1}.appointment-actions>*{flex:1}.appointment-proposal{grid-template-columns:1fr 1fr}.appointment-proposal button{grid-column:1/-1}}@media(max-width:420px){.appointment-form,.appointment-filters,.availability-row,.appointment-proposal{grid-template-columns:1fr}.appointment-form .wide{grid-column:auto}.appointment-actions{display:grid;grid-template-columns:1fr}.appointment-summary{align-items:flex-start;flex-wrap:wrap}.appointment-pagination{justify-content:space-between}}
</style>
