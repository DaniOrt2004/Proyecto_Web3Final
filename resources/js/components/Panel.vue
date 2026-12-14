<script setup>
import { computed, nextTick, onMounted, onUnmounted, reactive, ref } from 'vue';
import DirectorioCliente from './DirectorioCliente.vue';
import CitasPanel from './CitasPanel.vue';

const root = document.getElementById('panel-app');
const role = root?.dataset.role ?? 'cliente';
const user = root?.dataset.nombre ?? '';
const busy = ref(false), error = ref(''), notice = ref(''), tab = ref('inicio');
const services = ref([]), requests = ref([]), lawyers = ref([]), stats = ref(null), notifications = ref([]);
const notificationError = ref(''), notificationCount = ref(0), unreadMessages = ref(0), chatError = ref('');
const clients = ref([]), adminRequests = ref([]), reviews = ref([]), adminPayments = ref([]), adminAudit = ref([]), adminChats = ref([]);
const adminFilter = reactive({ q: '', estado: '', desde: '', hasta: '', calificacion: '', abogado: '', especialidad: '' });
const clientDetail = ref(null), lawyerDetail = ref(null), requestDetail = ref(null);
const adminConversation = ref(null), adminCaseCalls = ref(null);
const selectedAdminChat = ref(null), adminChatMessages = ref([]), adminChatBusy = ref(false), adminPaymentSummary = ref(null);
const adminPage = ref(1), adminLastPage = ref(1);
const documents = ref([]), selectedLawyer = ref(null);
const profile = reactive({ titulo: '', descripcion: '', precio_referencial: '' });
const clientProfile = reactive({ nombre: '', apellido: '', correo: '', telefono: '', direccion: '' });
const lawyerProfile = reactive({ numero_matricula: '', descripcion: '', experiencia_anios: 0, ciudad: '', telefono_profesional: '', especialidades: [] });
const specialtyOptions = ref([]), editingServiceId = ref(null), requestFilter = ref('');
const caseId = ref(null), messages = ref([]), payments = ref(null), callHistory = ref([]), callsAvailable = ref(false), callsAvailabilityKnown = ref(false), sendingMessage = ref(false), loadingCase = ref(false);
const chat = reactive({ contenido: '', archivo: null, monto: '', monto_acordado: '' });
const currentUserId = Number(root?.dataset.userId ?? 0);
const initialAppointmentId = Number(new URLSearchParams(window.location.search).get('cita') ?? 0);
const sessionMismatch = ref(false), sessionMismatchMessage = ref('');
const incomingCall = ref(null), activeCall = ref(null), callState = ref('idle'), callError = ref(''), callFeedback = ref(''), microphoneMuted = ref(false), cameraMuted = ref(false), callSeconds = ref(0), remoteAudio = ref(null), remoteVideo = ref(null), localVideo = ref(null);
const audioPlaybackError = ref(false), remoteAudioReady = ref(false);
const callContext = ref(null);
const callSoundEnabled = ref(false);
let casePoller, notificationPoller, incomingCallPoller, signalPoller, heartbeatPoller, callClock;
let peerConnection = null, localAudioStream = null, remoteMediaStream = null, lastSignalId = 0, processingSignals = false, connectedReported = false;
let pendingIceCandidates = [];
let callAudioContext = null, incomingToneInterval = null;
let sessionIdentityPoller = null, sessionCheckPromise = null;
const csrf = () => document.querySelector('meta[name="csrf-token"]')?.content ?? '';
function invalidatePanelSession(message) {
    if (sessionMismatch.value) return;
    sessionMismatch.value = true;
    sessionMismatchMessage.value = message;
    clearInterval(casePoller); clearInterval(notificationPoller); clearInterval(incomingCallPoller); clearInterval(sessionIdentityPoller);
    casePoller = notificationPoller = incomingCallPoller = sessionIdentityPoller = null;
    detenerAvisoSonoro(); releaseAudio();
    activeCall.value = null; incomingCall.value = null; callContext.value = null; callState.value = 'idle';
}

async function checkCurrentSession() {
    if (sessionMismatch.value) return true;
    if (sessionCheckPromise) return sessionCheckPromise;
    sessionCheckPromise = (async () => {
        try {
            const response = await fetch('/api/sesion', { credentials: 'same-origin', headers: { Accept: 'application/json' }, cache: 'no-store' });
            const session = await response.json();
            if (!response.ok || !session.autenticado) {
                invalidatePanelSession('Tu sesión venció o se cerró en otra pestaña. Vuelve a iniciar sesión.');
                return true;
            }
            if (Number(session.usuario?.id_usuario ?? 0) !== currentUserId) {
                invalidatePanelSession('Esta pestaña cambió a otra cuenta. Para mantener cliente y abogado conectados a la vez, usa dos navegadores o una ventana privada.');
                return true;
            }
            return false;
        } catch {
            return false;
        }
    })();
    try { return await sessionCheckPromise; }
    finally { sessionCheckPromise = null; }
}

const json = async (url, method = 'GET', body = null) => {
    if (sessionMismatch.value) throw new Error(sessionMismatchMessage.value);
    const opts = { method, credentials: 'same-origin', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf() } };
    if (body instanceof FormData) opts.body = body;
    else if (body) { opts.headers['Content-Type'] = 'application/json'; opts.body = JSON.stringify(body); }
    let response;
    try { response = await fetch(url, opts); }
    catch { throw new Error('No se pudo conectar con LegalConecta. Comprueba tu conexión e inténtalo nuevamente.'); }
    const isJson = response.headers.get('content-type')?.includes('application/json');
    const data = isJson ? await response.json().catch(() => ({})) : {};
    if (!response.ok) {
        if (response.status === 419) {
            invalidatePanelSession('La sesión de seguridad cambió en otra pestaña. Recarga esta página; para usar dos cuentas a la vez, abre cada una en un navegador distinto o en una ventana privada.');
            throw new Error(sessionMismatchMessage.value);
        }
        if ([401, 403].includes(response.status) && await checkCurrentSession()) throw new Error(sessionMismatchMessage.value);
        throw new Error(data.message ?? 'El servidor no pudo completar la operación. Inténtalo nuevamente.');
    }
    if (!isJson) {
        throw new Error('El servidor devolvió una respuesta inesperada. Vuelve a intentarlo.');
    }
    return data;
};

const visibleTabs = computed(() => role === 'administrador'
    ? [['inicio', 'Resumen'], ['abogados', 'Abogados'], ['clientes', 'Clientes'], ['servicios', 'Servicios'], ['solicitudes', 'Solicitudes'], ['chats', 'Chats'], ['citas', 'Citas'], ['pagos', 'Pagos'], ['resenas', 'Reseñas'], ['auditoria', 'Auditoría']] : role === 'abogado'
        ? [['inicio', 'Resumen'], ['solicitudes', 'Solicitudes'], ['citas', 'Agenda'], ['servicios', 'Mis servicios'], ['perfil', 'Perfil y documentos']]
        : [['inicio', 'Resumen'], ['directorio', 'Buscar abogados'], ['citas', 'Citas'], ['perfil', 'Mi perfil'], ['servicios', 'Buscar servicios'], ['solicitudes', 'Mis solicitudes']]);

async function cargar() {
    error.value = '';
    try {
        if (role === 'administrador') {
            const params = new URLSearchParams([...Object.entries(adminFilter).filter(([, value]) => value !== ''), ['page', String(adminPage.value)]]);
            const query = params.toString() ? `?${params}` : '';
            let paginated = null;
            if (tab.value === 'clientes') { paginated = (await json(`/api/admin/usuarios?rol=cliente&${params}`)).usuarios; clients.value = paginated.data; }
            else if (tab.value === 'servicios') { paginated = (await json(`/api/admin/servicios${query}`)).servicios; services.value = paginated.data; }
            else if (tab.value === 'solicitudes') { paginated = (await json(`/api/admin/solicitudes${query}`)).solicitudes; adminRequests.value = paginated.data; }
            else if (tab.value === 'chats') { paginated = (await json(`/api/admin/chats${query}`)).chats; adminChats.value = paginated.data; }
            else if (tab.value === 'pagos') { const data = await json(`/api/admin/pagos${query}`); paginated = data.pagos; adminPayments.value = paginated.data; adminPaymentSummary.value = data.resumen; }
            else if (tab.value === 'resenas') { paginated = (await json(`/api/admin/resenas${query}`)).resenas; reviews.value = paginated.data; }
            else if (tab.value === 'auditoria') { paginated = (await json(`/api/admin/auditoria${query}`)).acciones; adminAudit.value = paginated.data; }
            else if (tab.value === 'citas') { /* CitasPanel loads its authorized appointment list. */ }
            else {
                const [dashboard, lawyerPage] = await Promise.all([json('/api/admin/dashboard'), json(`/api/admin/abogados${query}`)]);
                stats.value = dashboard; paginated = lawyerPage.abogados; lawyers.value = paginated.data;
            }
            if (paginated) { adminPage.value = paginated.current_page; adminLastPage.value = paginated.last_page; }
        } else {
            const [requestData] = await Promise.all([json('/api/solicitudes')]); requests.value = requestData.solicitudes;
            if (role === 'abogado') {
                services.value = (await json('/api/servicios')).servicios;
                const data = await json('/api/abogado/perfil'); Object.assign(lawyerProfile, data.perfil);
                specialtyOptions.value = data.especialidades;
                lawyerProfile.especialidades = data.especialidades_seleccionadas.map(item => Number(item.id_especialidad));
                documents.value = data.documentos;
            } else if (role === 'cliente') {
                const data = await json('/api/cliente/perfil'); Object.assign(clientProfile, data.perfil);
                services.value = (await json('/api/servicios')).servicios;
            }
        }
    } catch (e) { error.value = e.message; }
}

async function solicitar(service) {
    const mensaje = window.prompt(`Describe brevemente tu consulta sobre “${service.titulo}”:`);
    if (mensaje === null) return;
    busy.value = true; error.value = '';
    try { const result = await json('/api/solicitudes', 'POST', { id_servicio: service.id_servicio, mensaje }); notice.value = result.message; await cargar(); }
    catch (e) { error.value = e.message; } finally { busy.value = false; }
}

async function estadoSolicitud(id, estado) {
    try { notice.value = (await json(`/api/solicitudes/${id}`, 'PATCH', { estado })).message; await cargar(); }
    catch (e) { error.value = e.message; }
}

async function enviarResena(id, form) {
    try {
        notice.value = (await json('/api/resenas', 'POST', { id_solicitud: id, calificacion: Number(form.calificacion.value), comentario: form.comentario.value })).message;
        await cargar();
    } catch (e) { error.value = e.message; }
}

async function crearServicio() {
    try { notice.value = (await json('/api/servicios', 'POST', profile)).message; Object.assign(profile, { titulo: '', descripcion: '', precio_referencial: '' }); await cargar(); }
    catch (e) { error.value = e.message; }
}

async function actualizarServicio(service, estado = service.estado) {
    try {
        await json(`/api/servicios/${service.id_servicio}`, 'PUT', {
            titulo: service.titulo, descripcion: service.descripcion, precio_referencial: service.precio_referencial,
            estado,
        });
        editingServiceId.value = null; notice.value = 'Servicio actualizado correctamente.'; await cargar();
    }
    catch (e) { error.value = e.message; }
}

async function guardarPerfilCliente() {
    try { notice.value = (await json('/api/cliente/perfil', 'PUT', clientProfile)).message; await cargar(); }
    catch (e) { error.value = e.message; }
}

async function decidirAbogado(lawyer, estado_aprobacion) {
    const motivo = estado_aprobacion === 'rechazado' ? window.prompt('Indica el motivo del rechazo:') : '';
    if (estado_aprobacion === 'rechazado' && !motivo?.trim()) return;
    try { await json(`/api/admin/abogados/${lawyer.id_abogado}`, 'PATCH', { estado_aprobacion, motivo }); await cargar(); }
    catch (e) { error.value = e.message; }
}

async function cambiarUsuario(account) {
    const estado = account.estado === 'activo' ? 'inactivo' : 'activo';
    const motivo = window.prompt(`Motivo para ${estado === 'inactivo' ? 'desactivar' : 'activar'} la cuenta (opcional):`) ?? '';
    try { notice.value = (await json(`/api/admin/usuarios/${account.id_usuario}`, 'PATCH', { estado, motivo })).message; await cargar(); }
    catch (e) { error.value = e.message; }
}

async function cambiarEstadoAbogado(abogado) {
    const estado = abogado.estado_usuario === 'activo' ? 'inactivo' : 'activo';
    const motivo = window.prompt(`Motivo para ${estado === 'inactivo' ? 'desactivar' : 'activar'} la cuenta (opcional):`) ?? '';
    try { notice.value = (await json(`/api/admin/usuarios/${abogado.id_usuario}`, 'PATCH', { estado, motivo })).message; await cargar(); }
    catch (e) { error.value = e.message; }
}

async function cambiarServicioAdmin(service) {
    const estado = service.estado === 'activo' ? 'inactivo' : 'activo';
    const motivo = window.prompt(`Motivo para ${estado === 'inactivo' ? 'desactivar' : 'activar'} el servicio (opcional):`) ?? '';
    try { notice.value = (await json(`/api/admin/servicios/${service.id_servicio}`, 'PATCH', { estado, motivo })).message; await cargar(); }
    catch (e) { error.value = e.message; }
}

async function moderarResena(review) {
    const estado_moderacion = review.estado_moderacion === 'visible' ? 'oculta' : 'visible';
    const motivo = window.prompt(`Registra el motivo para ${estado_moderacion === 'oculta' ? 'ocultar' : 'restaurar'} esta reseña:`);
    if (!motivo?.trim()) return;
    try { notice.value = (await json(`/api/admin/resenas/${review.id_resena}`, 'PATCH', { estado_moderacion, motivo })).message; await cargar(); }
    catch (e) { error.value = e.message; }
}

async function guardarPerfil() {
    try { notice.value = (await json('/api/abogado/perfil', 'PUT', lawyerProfile)).message; await cargar(); }
    catch (e) { error.value = e.message; }
}

async function subirDocumento() {
    const file = document.getElementById('documento-profesional')?.files?.[0]; if (!file) return;
    const body = new FormData(); body.append('archivo', file); body.append('tipo_documento', document.getElementById('tipo-documento').value);
    try { notice.value = (await json('/api/abogado/documentos', 'POST', body)).message; await cargar(); }
    catch (e) { error.value = e.message; }
}

async function verDocumentos(lawyer) {
    selectedLawyer.value = lawyer;
    try { documents.value = (await json(`/api/admin/abogados/${lawyer.id_abogado}/documentos`)).documentos; }
    catch (e) { error.value = e.message; }
}

async function revisarDocumento(doc, estado_revision) {
    const motivo = window.prompt('Motivo de la decisión (opcional):') ?? '';
    try { notice.value = (await json(`/api/admin/documentos/${doc.id_documento}`, 'PATCH', { estado_revision, motivo })).message; await verDocumentos(selectedLawyer.value); }
    catch (e) { error.value = e.message; }
}

async function verCliente(client) {
    try { clientDetail.value = (await json(`/api/admin/clientes/${client.id_usuario}`)).cliente; }
    catch (e) { error.value = e.message; }
}

async function verAbogado(lawyer) {
    try { lawyerDetail.value = (await json(`/api/admin/abogados/${lawyer.id_abogado}`)).abogado; }
    catch (e) { error.value = e.message; }
}

async function verSolicitud(request) {
    try { requestDetail.value = await json(`/api/admin/solicitudes/${request.id_solicitud}`); }
    catch (e) { error.value = e.message; }
}

async function abrirCasoAdmin(id) {
    adminConversation.value = null; adminCaseCalls.value = null;
    tab.value = 'solicitudes'; adminPage.value = 1;
    await Promise.all([cargar(), verSolicitud({ id_solicitud: id })]);
    window.scrollTo({ top: 0, behavior: 'smooth' });
}

async function verConversacionAdmin() {
    if (!requestDetail.value?.solicitud) return;
    const motivo = window.prompt('Motivo de consulta de la conversación privada:');
    if (!motivo?.trim()) return;
    try {
        const id = requestDetail.value.solicitud.id_solicitud;
        adminConversation.value = (await json(`/api/admin/solicitudes/${id}/conversacion?motivo=${encodeURIComponent(motivo.trim())}`)).mensajes;
        adminCaseCalls.value = null;
    } catch (e) { error.value = e.message; }
}

async function verChatAdmin(chatItem) {
    const motivo = window.prompt('Indica el motivo para consultar esta conversación privada:');
    if (!motivo?.trim()) return;
    selectedAdminChat.value = chatItem; adminChatBusy.value = true; adminChatMessages.value = []; error.value = '';
    try {
        adminChatMessages.value = (await json(`/api/admin/solicitudes/${chatItem.id_solicitud}/conversacion?motivo=${encodeURIComponent(motivo.trim())}`)).mensajes;
    } catch (e) { error.value = e.message; selectedAdminChat.value = null; }
    finally { adminChatBusy.value = false; }
}

async function verLlamadasCasoAdmin() {
    if (!requestDetail.value?.solicitud) return;
    const motivo = window.prompt('Motivo de consulta del historial de llamadas:');
    if (!motivo?.trim()) return;
    try {
        const id = requestDetail.value.solicitud.id_solicitud;
        adminCaseCalls.value = (await json(`/api/admin/solicitudes/${id}/llamadas?motivo=${encodeURIComponent(motivo.trim())}`)).llamadas;
        adminConversation.value = null;
    } catch (e) { error.value = e.message; }
}

async function actualizarEstadoSolicitudAdmin(estado) {
    const motivo = window.prompt('Indica el motivo del cambio administrativo:');
    if (!motivo?.trim() || !requestDetail.value?.solicitud) return;
    try {
        notice.value = (await json(`/api/admin/solicitudes/${requestDetail.value.solicitud.id_solicitud}`, 'PATCH', { estado, motivo })).message;
        await verSolicitud({ id_solicitud: requestDetail.value.solicitud.id_solicitud }); await cargar();
    } catch (e) { error.value = e.message; }
}

function filtrarAdmin() { adminPage.value = 1; cargar(); }
function cambiarPaginaAdmin(delta) { adminPage.value = Math.min(adminLastPage.value, Math.max(1, adminPage.value + delta)); cargar(); }
function seleccionarTab(next) {
    clearInterval(casePoller); caseId.value = null; tab.value = next; adminPage.value = 1; adminLastPage.value = 1;
    if (next !== 'chats') { selectedAdminChat.value = null; adminChatMessages.value = []; }
    Object.assign(adminFilter, { q: '', estado: '', desde: '', hasta: '', calificacion: '', abogado: '', especialidad: '' });
    cargar();
}

function abrirCitasParaAbogado(lawyer) {
    selectedLawyer.value = lawyer;
    seleccionarTab('citas');
}

async function abrirCaso(request) {
    caseId.value = request.id_solicitud; tab.value = 'caso'; messages.value = []; unreadMessages.value = 0; callsAvailable.value = false; callsAvailabilityKnown.value = false;
    clearInterval(casePoller);
    await cargarCaso();
    if (!chatError.value) casePoller = setInterval(cargarCaso, 3000);
}

async function abrirCasoPorId(id) {
    error.value = '';
    try {
        const requestData = await json('/api/solicitudes');
        requests.value = requestData.solicitudes;
        const request = requests.value.find(item => Number(item.id_solicitud) === Number(id));
        if (!request || !['aceptada', 'finalizada'].includes(request.estado)) {
            error.value = 'La conversación de esta cita todavía no está disponible.';
            return;
        }
        await abrirCaso(request);
    } catch (e) { error.value = e.message; }
}

async function cargarCaso() {
    if (!caseId.value || loadingCase.value) return;
    loadingCase.value = true;
    try {
        const lastId = messages.value.length ? Math.max(...messages.value.map(message => Number(message.id_mensaje))) : null;
        const [chatData, paymentData, callData] = await Promise.all([
            json(`/api/casos/${caseId.value}/mensajes${lastId === null ? '' : `?after=${lastId}`}`), json(`/api/casos/${caseId.value}/pagos`), json(`/api/casos/${caseId.value}/llamadas`),
        ]);
        messages.value = (lastId === null ? chatData.mensajes : [...messages.value, ...chatData.mensajes]).slice(-100);
        payments.value = paymentData; callHistory.value = callData.llamadas; callsAvailable.value = callData.disponible === true; callsAvailabilityKnown.value = true; unreadMessages.value = Number(chatData.no_leidos ?? 0); chatError.value = '';
        error.value = '';
        if (unreadMessages.value > 0) {
            const result = await json(`/api/casos/${caseId.value}/mensajes/leidos`, 'POST', {});
            const readAt = result.leido_at;
            messages.value = messages.value.map(message => Number(message.id_remitente) !== currentUserId && !message.leido_at ? { ...message, leido_at: readAt } : message);
            unreadMessages.value = 0;
        }
    } catch (e) { chatError.value = e.message; error.value = e.message; clearInterval(casePoller); }
    finally { loadingCase.value = false; }
}

async function enviarMensaje() {
    if (caseFinalized.value || sendingMessage.value) return;
    if (!chat.contenido.trim() && !chat.archivo) { error.value = 'Escribe un mensaje o selecciona un archivo.'; return; }
    const body = new FormData(); if (chat.contenido.trim()) body.append('contenido', chat.contenido.trim()); if (chat.archivo) body.append('archivo', chat.archivo);
    sendingMessage.value = true;
    try { await json(`/api/casos/${caseId.value}/mensajes`, 'POST', body); chat.contenido = ''; chat.archivo = null; const attachmentInput = document.querySelector('.chat-send input[type="file"]'); if (attachmentInput) attachmentInput.value = ''; await cargarCaso(); }
    catch (e) { error.value = e.message; }
    finally { sendingMessage.value = false; }
}

async function reintentarChat() {
    await cargarCaso();
    if (!chatError.value && caseId.value) casePoller = setInterval(cargarCaso, 3000);
}

const caseFinalized = computed(() => requests.value.some(request => Number(request.id_solicitud) === Number(caseId.value) && request.estado === 'finalizada'));

async function guardarMonto() {
    try { await json(`/api/casos/${caseId.value}/monto`, 'PUT', { monto_acordado: chat.monto_acordado }); await cargarCaso(); }
    catch (e) { error.value = e.message; }
}

async function subirQr() {
    const body = new FormData(); if (chat.qr) body.append('qr', chat.qr);
    try { notice.value = (await json('/api/abogado/qr', 'POST', body)).message; }
    catch (e) { error.value = e.message; }
}

async function registrarPago() {
    const body = new FormData(); body.append('monto', chat.monto); if (chat.comprobante) body.append('comprobante', chat.comprobante);
    if (chat.referencia) body.append('referencia', chat.referencia);
    try { notice.value = (await json(`/api/casos/${caseId.value}/pagos`, 'POST', body)).message; chat.monto = ''; await cargarCaso(); }
    catch (e) { error.value = e.message; }
}

async function revisarPago(payment, estado) {
    try {
        const result = await json(`/api/casos/${caseId.value}/pagos/${payment.id_pago}`, 'PATCH', { estado });
        notice.value = estado === 'confirmado'
            ? 'Comprobante aprobado. El saldo pendiente se actualizó.'
            : (result.message || 'Comprobante rechazado.');
        await cargarCaso();
    }
    catch (e) { error.value = e.message; }
}

function callErrorMessage(error, medio = activeCall.value?.medio) {
    if (error?.name === 'NotAllowedError' || error?.name === 'PermissionDeniedError') return medio === 'video' ? 'No se concedió permiso para usar la cámara y el micrófono. Permite ambos accesos e inténtalo nuevamente.' : 'No se concedió permiso para usar el micrófono. Permite el acceso e inténtalo nuevamente.';
    if (error?.name === 'NotFoundError' || error?.name === 'DevicesNotFoundError') return medio === 'video' ? 'No se encontró una cámara o un micrófono disponible en este dispositivo.' : 'No se encontró un micrófono disponible en este dispositivo.';
    if (error?.name === 'NotReadableError' || error?.name === 'TrackStartError') return medio === 'video' ? 'No se pudo abrir la cámara o el micrófono. Comprueba si otra aplicación los está usando.' : 'No se pudo abrir el micrófono. Comprueba que otra aplicación no lo esté usando.';
    return error?.message || 'No se pudo establecer la llamada. Comprueba tu conexión e inténtalo nuevamente.';
}

function releaseAudio() {
    clearInterval(signalPoller); clearInterval(heartbeatPoller); clearInterval(callClock);
    signalPoller = heartbeatPoller = callClock = null;
    if (peerConnection) { peerConnection.onicecandidate = null; peerConnection.ontrack = null; peerConnection.close(); peerConnection = null; }
    if (localAudioStream) { localAudioStream.getTracks().forEach(track => track.stop()); localAudioStream = null; }
    if (remoteAudio.value) { remoteAudio.value.pause(); remoteAudio.value.srcObject = null; }
    if (remoteVideo.value) { remoteVideo.value.pause(); remoteVideo.value.srcObject = null; }
    if (localVideo.value) localVideo.value.srcObject = null;
    remoteMediaStream = null;
    pendingIceCandidates = []; lastSignalId = 0; processingSignals = false; connectedReported = false; audioPlaybackError.value = false; remoteAudioReady.value = false; microphoneMuted.value = false; cameraMuted.value = false;
}

function refreshCallTimer() {
    const connectedAt = activeCall.value?.conectada_at;
    callSeconds.value = connectedAt ? Math.max(0, Math.floor((Date.now() - new Date(connectedAt).getTime()) / 1000)) : 0;
}

function startCallPolling(callId) {
    clearInterval(signalPoller); clearInterval(heartbeatPoller); clearInterval(callClock);
    signalPoller = setInterval(() => pollCall(callId), 1400);
    heartbeatPoller = setInterval(() => json(`/api/llamadas/${callId}/latido`, 'POST', {}).catch(e => { callError.value = e.message; }), 10000);
    callClock = setInterval(refreshCallTimer, 1000);
    pollCall(callId);
}

async function sendSignal(callId, type, content) {
    await json(`/api/llamadas/${callId}/senales`, 'POST', { tipo: type, contenido: content });
}

async function processSignal(signal, callId) {
    if (!peerConnection) return;
    if (signal.tipo === 'offer') {
        if (peerConnection.remoteDescription) return;
        await peerConnection.setRemoteDescription(signal.contenido);
        for (const candidate of pendingIceCandidates) await peerConnection.addIceCandidate(new RTCIceCandidate(candidate));
        pendingIceCandidates = [];
        const answer = await peerConnection.createAnswer();
        await peerConnection.setLocalDescription(answer);
        await sendSignal(callId, 'answer', { type: answer.type, sdp: answer.sdp });
    } else if (signal.tipo === 'answer') {
        if (!peerConnection.remoteDescription) {
            await peerConnection.setRemoteDescription(signal.contenido);
            for (const candidate of pendingIceCandidates) await peerConnection.addIceCandidate(new RTCIceCandidate(candidate));
            pendingIceCandidates = [];
        }
    } else if (signal.tipo === 'ice-candidate') {
        if (!signal.contenido?.candidate) return;
        if (peerConnection.remoteDescription) await peerConnection.addIceCandidate(new RTCIceCandidate(signal.contenido));
        else pendingIceCandidates.push(signal.contenido);
    }
}

async function pollCall(callId) {
    if (processingSignals || !activeCall.value || Number(activeCall.value.id_llamada) !== Number(callId)) return;
    processingSignals = true;
    try {
        const [stateData, signalData] = await Promise.all([
            json(`/api/llamadas/${callId}/estado`), json(`/api/llamadas/${callId}/senales?after=${lastSignalId}`),
        ]);
        const status = stateData.llamada.estado;
        if (!['ringing', 'accepted'].includes(status)) { await closeCallFromRemote(status); return; }
        activeCall.value = stateData.llamada;
        callState.value = status === 'ringing' ? 'ringing' : (peerConnection?.connectionState === 'connected' ? 'connected' : 'connecting');
        for (const signal of signalData.senales) {
            try {
                await processSignal(signal, callId);
                lastSignalId = Number(signal.id_senal);
            } catch (e) {
                if (!/SessionDescription|SDP|remote description|description/i.test(`${e?.name ?? ''} ${e?.message ?? ''}`)) throw e;

                const detail = e?.message ? ` Detalle del navegador: ${e.message}` : '';
                const message = `No se pudo negociar el formato de audio. La llamada se cerró; inicia otra llamada.${detail}`;
                try { await json(`/api/llamadas/${callId}/finalizar`, 'POST', {}); }
                catch (endError) { callError.value = `${message} No se pudo confirmar el cierre en el servidor: ${endError.message}`; }
                await finishLocalCall('ended');
                callError.value = message;
                return;
            }
        }
        if (signalData.senales.length) await json(`/api/llamadas/${callId}/senales/confirmar`, 'POST', { ids: signalData.senales.map(signal => signal.id_senal) });
        if (!audioPlaybackError.value) callError.value = '';
    } catch (e) { callError.value = e.message; }
    finally { processingSignals = false; }
}

async function adquirirMicrofono(medio = 'audio') {
    if (!window.isSecureContext || !navigator.mediaDevices?.getUserMedia || !window.RTCPeerConnection) {
        throw new Error('Este navegador requiere HTTPS o un origen local seguro y compatibilidad con WebRTC para realizar llamadas.');
    }
    if (localAudioStream?.getAudioTracks().some(track => track.readyState === 'live') && (medio !== 'video' || localAudioStream.getVideoTracks().some(track => track.readyState === 'live'))) return localAudioStream;

    let timeoutId;
    const capture = navigator.mediaDevices.getUserMedia({
        audio: { echoCancellation: true, noiseSuppression: true, autoGainControl: true },
        video: medio === 'video' ? { facingMode: 'user', width: { ideal: 1280 }, height: { ideal: 720 } } : false,
    });
    try {
        localAudioStream = await Promise.race([
            capture,
            new Promise((_, reject) => {
                timeoutId = window.setTimeout(() => {
                    const timeout = new Error('El navegador no respondió al permiso del micrófono. Revisa el permiso y vuelve a intentarlo.');
                    timeout.name = 'TimeoutError';
                    reject(timeout);
                }, 15000);
            }),
        ]);
        return localAudioStream;
    } catch (error) {
        if (error?.name === 'TimeoutError') capture.then(stream => stream.getTracks().forEach(track => track.stop())).catch(() => {});
        throw new Error(callErrorMessage(error, medio));
    } finally { window.clearTimeout(timeoutId); }
}

async function preparePeer(call, initiator) {
    if (!localAudioStream) throw new Error('No hay un micrófono preparado para esta llamada.');
    const { iceServers } = await json(`/api/llamadas/${call.id_llamada}/configuracion-ice`);
    peerConnection = new RTCPeerConnection({ iceServers });
    localAudioStream.getTracks().forEach(track => peerConnection.addTrack(track, localAudioStream));
    await nextTick();
    if (call.medio === 'video' && localVideo.value) {
        localVideo.value.srcObject = new MediaStream(localAudioStream.getVideoTracks());
        await localVideo.value.play().catch(() => {});
    }
    peerConnection.onicecandidate = event => {
        if (event.candidate && activeCall.value && Number(activeCall.value.id_llamada) === Number(call.id_llamada)) {
            sendSignal(call.id_llamada, 'ice-candidate', event.candidate.toJSON()).catch(e => { callError.value = e.message; });
        }
    };
    peerConnection.ontrack = event => {
        if (!event.track) return;
        const stream = event.streams?.[0] ?? remoteMediaStream ?? new MediaStream();
        if (!stream.getTracks().some(track => track.id === event.track.id)) stream.addTrack(event.track);
        remoteMediaStream = stream;
        if (remoteAudio.value && event.track.kind === 'audio') {
            const callId = Number(activeCall.value?.id_llamada);
            const audioElement = remoteAudio.value;
            audioElement.srcObject = new MediaStream(stream.getAudioTracks());
            audioElement.muted = false;
            audioElement.volume = 1;
            remoteAudioReady.value = true;
            audioElement.play().catch(error => {
                if (error?.name === 'AbortError' || !activeCall.value || Number(activeCall.value.id_llamada) !== callId) return;
                audioPlaybackError.value = true;
                callError.value = 'El navegador bloqueó la reproducción automática. Pulsa «Activar audio» para escuchar.';
            });
        }
        if (remoteVideo.value && event.track.kind === 'video') {
            remoteVideo.value.srcObject = new MediaStream(stream.getVideoTracks());
            remoteVideo.value.play().catch(() => { callError.value = 'No se pudo reproducir el video recibido. Revisa la reproducción del navegador.'; });
        }
    };
    peerConnection.onconnectionstatechange = () => {
        if (!peerConnection) return;
        if (peerConnection.connectionState === 'connected') {
            callState.value = 'connected';
            if (!audioPlaybackError.value) callError.value = '';
            if (!connectedReported) {
                connectedReported = true;
                json(`/api/llamadas/${call.id_llamada}/conectada`, 'POST', {}).then(result => {
                    if (activeCall.value && Number(activeCall.value.id_llamada) === Number(call.id_llamada)) activeCall.value = result.llamada;
                    refreshCallTimer();
                }).catch(e => { callError.value = e.message; });
            }
        }
        else if (peerConnection.connectionState === 'disconnected') callState.value = 'reconnecting';
        else if (peerConnection.connectionState === 'failed') {
            callState.value = 'failed'; callError.value = 'No se pudo conectar el audio y video. Inténtalo nuevamente desde una red compatible.';
            finalizarLlamada();
        }
    };
    if (initiator) {
        const offer = await peerConnection.createOffer();
        await peerConnection.setLocalDescription(offer);
        await sendSignal(call.id_llamada, 'offer', { type: offer.type, sdp: offer.sdp });
    }
    startCallPolling(call.id_llamada);
}

async function iniciarLlamada(context = null, medio = 'audio') {
    const appointment = context?.id_cita ? context : null;
    if ((!appointment && (caseFinalized.value || !caseId.value)) || activeCall.value || incomingCall.value) return;
    if (appointment && appointment.estado !== 'confirmada') return;
    callContext.value = appointment ? { tipo: 'cita', id: Number(appointment.id_cita), contact: appointment.contacto } : { tipo: 'caso', id: Number(caseId.value) };
    callError.value = ''; callFeedback.value = '';
    try {
        await adquirirMicrofono(medio);
        const endpoint = appointment ? `/api/citas/${appointment.id_cita}/llamadas` : `/api/casos/${caseId.value}/llamadas`;
        const result = await json(endpoint, 'POST', { medio });
        activeCall.value = result.llamada; callState.value = 'ringing';
        await preparePeer(result.llamada, true);
    } catch (e) {
        callError.value = callErrorMessage(e, medio);
        if (activeCall.value?.id_llamada) await json(`/api/llamadas/${activeCall.value.id_llamada}/cancelar`, 'POST', {}).catch(cancelError => { callError.value += ` No se pudo confirmar la cancelación: ${cancelError.message}`; });
        releaseAudio(); activeCall.value = null; callState.value = 'idle'; await cargarCaso();
        callContext.value = null;
    }
}

async function activarSonidoLlamadas() {
    try {
        const AudioContextClass = window.AudioContext || window.webkitAudioContext;
        if (!AudioContextClass) throw new Error('Este navegador no admite avisos sonoros de llamadas.');
        callAudioContext ??= new AudioContextClass();
        await callAudioContext.resume();
        callSoundEnabled.value = callAudioContext.state === 'running';
        if (incomingCall.value) iniciarAvisoSonoro();
    } catch (e) {
        callError.value = e.message || 'No se pudo activar el sonido de llamadas.';
    }
}

function detenerAvisoSonoro() {
    clearInterval(incomingToneInterval);
    incomingToneInterval = null;
}

function emitirTonoEntrante() {
    if (!callSoundEnabled.value || callAudioContext?.state !== 'running') return;
    try {
        const oscillator = callAudioContext.createOscillator();
        const volume = callAudioContext.createGain();
        oscillator.frequency.value = 720;
        volume.gain.setValueAtTime(0.035, callAudioContext.currentTime);
        volume.gain.exponentialRampToValueAtTime(0.001, callAudioContext.currentTime + 0.24);
        oscillator.connect(volume); volume.connect(callAudioContext.destination);
        oscillator.start(); oscillator.stop(callAudioContext.currentTime + 0.25);
    } catch { /* The visual incoming call remains available if audio is blocked. */ }
}

function iniciarAvisoSonoro() {
    if (!callSoundEnabled.value || incomingToneInterval) return;
    emitirTonoEntrante();
    incomingToneInterval = setInterval(emitirTonoEntrante, 1800);
}

async function cargarLlamadasEntrantes() {
    if (!['cliente', 'abogado'].includes(role)) return;
    try {
        const result = await json('/api/llamadas/entrantes');
        callsAvailable.value = result.disponible === true || callsAvailable.value;
        if (!activeCall.value) {
            const previous = incomingCall.value;
            incomingCall.value = result.entrantes[0] ?? null;
            if (incomingCall.value && Number(incomingCall.value.id_llamada) !== Number(previous?.id_llamada)) {
                iniciarAvisoSonoro();
                await cargarNotificaciones();
            }
            if (!incomingCall.value) detenerAvisoSonoro();
            if (previous && !incomingCall.value) {
                const state = await json(`/api/llamadas/${previous.id_llamada}/estado`);
                if (state.llamada.estado === 'missed') {
                    callFeedback.value = 'Perdiste una llamada de voz.';
                    setTimeout(() => { callFeedback.value = ''; }, 7000);
                }
            }
        }
    } catch (e) { callError.value = e.message; }
}

async function reintentarLlamada() {
    callError.value = '';
    if (activeCall.value) await pollCall(activeCall.value.id_llamada);
    else await cargarLlamadasEntrantes();
}

async function aceptarLlamada() {
    if (!incomingCall.value) return;
    const call = incomingCall.value;
    callError.value = ''; callFeedback.value = '';
    detenerAvisoSonoro();
    try {
        if (call.id_cita) {
            callContext.value = { tipo: 'cita', id: Number(call.id_cita), contact: `${call.iniciador_nombre} ${call.iniciador_apellido}` };
        } else {
            const request = requests.value.find(item => Number(item.id_solicitud) === Number(call.id_solicitud));
            if (!request || request.estado !== 'aceptada') throw new Error('El caso de esta llamada ya no está disponible.');
            callContext.value = { tipo: 'caso', id: Number(request.id_solicitud), contact: role === 'cliente' ? request.abogado : request.cliente };
            await adquirirMicrofono(call.medio ?? 'audio');
            await abrirCaso(request);
        }
        if (call.id_cita) await adquirirMicrofono(call.medio ?? 'audio');
        const result = await json(`/api/llamadas/${call.id_llamada}/aceptar`, 'POST', {});
        incomingCall.value = null; activeCall.value = result.llamada; callState.value = 'connecting';
        await preparePeer(result.llamada, false);
    } catch (e) {
        callError.value = callErrorMessage(e, call.medio ?? 'audio');
        if (activeCall.value?.id_llamada) await json(`/api/llamadas/${activeCall.value.id_llamada}/finalizar`, 'POST', {}).catch(endError => { callError.value += ` No se pudo confirmar el cierre: ${endError.message}`; });
        releaseAudio(); activeCall.value = null; callState.value = 'idle';
        callContext.value = null;
    }
}

async function rechazarLlamada() {
    if (!incomingCall.value) return;
    const call = incomingCall.value;
    detenerAvisoSonoro();
    try { await json(`/api/llamadas/${call.id_llamada}/rechazar`, 'POST', {}); incomingCall.value = null; await cargarCaso(); }
    catch (e) { callError.value = e.message; }
}

async function cancelarLlamada() {
    if (!activeCall.value) return;
    try { await json(`/api/llamadas/${activeCall.value.id_llamada}/cancelar`, 'POST', {}); await finishLocalCall('cancelled'); }
    catch (e) { callError.value = e.message; }
}

async function finalizarLlamada() {
    if (!activeCall.value) return;
    try { await json(`/api/llamadas/${activeCall.value.id_llamada}/finalizar`, 'POST', {}); await finishLocalCall('ended'); }
    catch (e) { callError.value = e.message; }
}

async function finishLocalCall(status) {
    const messages = { rejected: 'La llamada fue rechazada.', cancelled: 'Llamada cancelada.', missed: 'La llamada quedó como perdida.', ended: 'Llamada finalizada.' };
    detenerAvisoSonoro(); releaseAudio(); activeCall.value = null; incomingCall.value = null; callState.value = 'idle';
    callFeedback.value = messages[status] ?? 'La llamada terminó.';
    setTimeout(() => { callFeedback.value = ''; }, 7000);
    if (callContext.value?.tipo === 'cita') window.dispatchEvent(new Event('citas:actualizar'));
    if (callContext.value?.tipo === 'caso' && caseId.value) await cargarCaso();
    callContext.value = null;
}

async function closeCallFromRemote(status) { await finishLocalCall(status); }

function toggleMicrophone() {
    microphoneMuted.value = !microphoneMuted.value;
    localAudioStream?.getAudioTracks().forEach(track => { track.enabled = !microphoneMuted.value; });
}

function toggleCamera() {
    cameraMuted.value = !cameraMuted.value;
    localAudioStream?.getVideoTracks().forEach(track => { track.enabled = !cameraMuted.value; });
}

async function reanudarAudio() {
    const element = remoteAudio.value;
    if (!element?.srcObject) {
        callError.value = 'Todavía no llega audio de la otra persona. Comprueben que ambos micrófonos estén permitidos y activos.';
        return;
    }
    try { element.muted = false; element.volume = 1; await element.play(); audioPlaybackError.value = false; callError.value = ''; }
    catch (e) { callError.value = callErrorMessage(e); }
}

const formattedCallDuration = computed(() => `${String(Math.floor(callSeconds.value / 60)).padStart(2, '0')}:${String(callSeconds.value % 60).padStart(2, '0')}`);
const callStateLabel = computed(() => {
    const media = activeCall.value?.medio === 'video' ? 'audio y video' : 'audio';
    return ({ ringing: 'Llamando…', connecting: `Conectando ${media}…`, reconnecting: `Reconectando ${media}…`, connected: activeCall.value?.medio === 'video' ? 'Videollamada conectada' : 'En llamada', failed: 'Conexión interrumpida' }[callState.value] ?? '');
});
const activeCallContact = computed(() => {
    if (callContext.value?.contact) return callContext.value.contact;
    if (activeCall.value?.id_cita) return `Cita #${activeCall.value.id_cita}`;
    const request = requests.value.find(item => Number(item.id_solicitud) === Number(activeCall.value?.id_solicitud));
    return request ? (role === 'cliente' ? request.abogado : request.cliente) : 'Participante del caso';
});
const callHistoryLabel = status => ({ ringing: 'Llamando', accepted: 'En curso', rejected: 'Rechazada', cancelled: 'Cancelada', missed: 'Perdida', ended: 'Finalizada' }[status] ?? status);
const formatSeconds = seconds => `${Math.floor(Number(seconds ?? 0) / 60)} min ${Number(seconds ?? 0) % 60} s`;
const formatCallDate = value => Number.isNaN(new Date(value).getTime()) ? value : new Intl.DateTimeFormat('es-BO', { dateStyle: 'short', timeStyle: 'short' }).format(new Date(value));

async function cargarNotificaciones() {
    try {
        const result = await json('/api/notificaciones');
        notifications.value = result.notificaciones;
        notificationCount.value = Number(result.no_leidas ?? 0);
        notificationError.value = '';
    } catch (e) { notificationError.value = e.message; }
}

async function marcarNotificacion(notification) {
    try {
        const result = await json(`/api/notificaciones/${notification.id_notificacion}/leer`, 'POST', {});
        notification.leido_at = result.leido_at; notificationCount.value = Number(result.no_leidas ?? 0);
        notificationError.value = '';
        return true;
    } catch (e) { notificationError.value = e.message; return false; }
}

async function marcarTodasLeidas() {
    try {
        const result = await json('/api/notificaciones/leer-todas', 'POST', {});
        notifications.value.forEach(notification => { if (!notification.leido_at) notification.leido_at = result.leido_at; });
        notificationCount.value = 0;
    } catch (e) { notificationError.value = e.message; }
}

async function abrirNotificacion(notification) {
    if (!notification.leido_at) await marcarNotificacion(notification);
    if (notification.url) location.href = notification.url;
}

onMounted(async () => {
    // A browser session is shared by all tabs. Detect a login performed as
    // another role before any pollers begin issuing requests as the new user.
    if (await checkCurrentSession()) return;
    sessionIdentityPoller = setInterval(checkCurrentSession, 5000);
    window.addEventListener('focus', checkCurrentSession);
    const tabFromUrl = new URLSearchParams(location.search).get('tab') || location.hash.slice(1);
    if (visibleTabs.value.some(item => item[0] === tabFromUrl)) tab.value = tabFromUrl;
    const lawyerFromUrl = Number(new URLSearchParams(location.search).get('abogado') ?? 0);
    if (lawyerFromUrl) selectedLawyer.value = { id_abogado: lawyerFromUrl };
    await cargar();
    await cargarNotificaciones();
    if (['cliente', 'abogado'].includes(role)) await cargarLlamadasEntrantes();
    const incomingCallId = Number(new URLSearchParams(location.search).get('aceptar_llamada') ?? 0);
    if (incomingCallId) {
        history.replaceState(null, '', `${location.pathname}${location.hash}`);
        for (let attempt = 0; attempt < 5 && Number(incomingCall.value?.id_llamada) !== incomingCallId; attempt++) {
            await new Promise(resolve => setTimeout(resolve, 500));
            await cargarLlamadasEntrantes();
        }
        if (Number(incomingCall.value?.id_llamada) === incomingCallId) await aceptarLlamada();
        else callError.value = 'La llamada ya no está disponible. Actualiza la vista y vuelve a intentarlo.';
    }
    const caseFromUrl = Number(new URLSearchParams(location.search).get('caso') ?? 0);
    const request = requests.value.find(item => Number(item.id_solicitud) === caseFromUrl);
    if (request && ['aceptada', 'finalizada'].includes(request.estado)) await abrirCaso(request);
    notificationPoller = setInterval(cargarNotificaciones, 5000);
    if (['cliente', 'abogado'].includes(role)) incomingCallPoller = setInterval(cargarLlamadasEntrantes, 2500);
});
onUnmounted(() => { clearInterval(casePoller); clearInterval(notificationPoller); clearInterval(incomingCallPoller); clearInterval(sessionIdentityPoller); window.removeEventListener('focus', checkCurrentSession); detenerAvisoSonoro(); releaseAudio(); callAudioContext?.close().catch(() => {}); });
</script>

<template>
  <div class="panel-shell">
    <aside class="sidebar"><a class="brand" href="/">Legal<span>Conecta</span></a><p class="identity">{{ user }}<small>{{ role }}</small></p>
      <nav><button v-for="item in visibleTabs" :key="item[0]" :class="{ active: tab === item[0] }" @click="seleccionarTab(item[0])">{{ item[1] }}</button></nav>
      <div class="side-bottom"><button @click="tab = 'avisos'; cargarNotificaciones()">Notificaciones <span v-if="notificationCount">{{ notificationCount }}</span></button><button v-if="['cliente','abogado'].includes(role)" class="sound-toggle" :disabled="callSoundEnabled" @click="activarSonidoLlamadas">{{ callSoundEnabled ? 'Sonido de llamadas activado' : 'Activar sonido de llamadas' }}</button><form method="post" action="/salir"><input type="hidden" name="_token" :value="csrf()"><button>Cerrar sesión</button></form></div>
    </aside>
    <main class="content"><header class="page-head"><div><span class="eyebrow">Espacio personal</span><h1>{{ tab === 'caso' ? `Caso #${caseId}` : (visibleTabs.find(x => x[0] === tab)?.[1] ?? 'Notificaciones') }}</h1></div><a href="/">Ver sitio público ↗</a></header>
      <div v-if="sessionMismatch" class="alert session-notice"><b>Esta pestaña ya no corresponde a la cuenta que inició sesión.</b><p>{{ sessionMismatchMessage }}</p><p>Abre el panel del cliente y el del abogado en navegadores distintos (por ejemplo, Chrome y Edge) o usa una ventana privada para la segunda cuenta.</p><a href="/acceso">Ir al inicio de sesión</a></div>
      <template v-else>
      <div v-if="error" class="alert error">{{ error }}</div><div v-if="callError" class="alert error">{{ callError }} <button class="secondary" @click="reintentarLlamada">Reintentar</button></div><div v-if="callFeedback" class="alert">{{ callFeedback }}</div><div v-if="notice" class="alert">{{ notice }}</div><div v-if="busy" class="muted">Procesando…</div>
      <DirectorioCliente v-if="tab === 'directorio' && role === 'cliente'" @agendar="abrirCitasParaAbogado" />
      <CitasPanel v-if="tab === 'citas'" :role="role" :requests="requests" :initial-lawyer-id="selectedLawyer?.id_abogado ?? ''" :initial-appointment-id="initialAppointmentId" @agendar-listo="cargar" @abrir-caso="abrirCasoPorId" @sesion-cambiada="invalidatePanelSession" />
      <template v-if="['inicio','abogados'].includes(tab) && role === 'administrador' && stats">
        <template v-if="tab === 'inicio'">
          <section class="stats admin-stats"><article><b>{{ stats.usuarios }}</b><span>Usuarios</span></article><article><b>{{ stats.clientes }}</b><span>Clientes</span></article><article><b>{{ stats.abogados }}</b><span>Abogados</span></article><article><b>{{ stats.servicios }}</b><span>Servicios</span></article><article><b>{{ stats.solicitudes }}</b><span>Solicitudes</span></article><article><b>{{ stats.resenas }}</b><span>Reseñas · promedio {{ stats.calificacion_promedio }}/5</span></article><article><b>{{ stats.pagos_confirmados }} Bs</b><span>Pagos confirmados</span></article><article><b>{{ stats.pagos_pendientes }} Bs</b><span>Pagos pendientes</span></article></section>
          <section class="cards admin-charts"><article class="card"><h2>Abogados por estado</h2><p v-for="item in stats.abogados_por_estado" :key="item.estado" class="row"><span>{{ item.estado }}</span><b>{{ item.total }}</b></p><h3>Usuarios activos e inactivos</h3><p v-for="item in stats.usuarios_por_estado" :key="item.estado" class="row"><span>{{ item.estado }}</span><b>{{ item.total }}</b></p><h3>Servicios por estado</h3><p v-for="item in stats.servicios_por_estado" :key="item.estado" class="row"><span>{{ item.estado }}</span><b>{{ item.total }}</b></p></article><article class="card"><h2>Solicitudes por estado</h2><p v-for="item in stats.solicitudes_por_estado" :key="item.estado" class="row"><span>{{ item.estado }}</span><b>{{ item.total }}</b></p><h3>Pagos</h3><p v-for="item in stats.pagos_por_estado" :key="item.estado" class="row"><span>{{ item.estado }}</span><b>{{ item.total }}</b></p></article><article class="card"><h2>Especialidades</h2><p v-for="item in stats.abogados_por_especialidad" :key="item.id_especialidad" class="row"><span>{{ item.nombre }}</span><b>{{ item.total }}</b></p></article><article class="card"><h2>Actividad mensual · solicitudes</h2><div v-for="item in stats.actividad_solicitudes" :key="item.periodo" class="chart-row"><span>{{ item.periodo }}</span><span class="bar-track"><i :style="{ width: `${Math.min(100, Math.max(4, Number(item.solicitudes) * 8))}%` }"></i></span><b>{{ item.solicitudes }}</b></div><h3>Pagos confirmados por mes · Bs</h3><div v-for="item in stats.actividad_pagos" :key="item.periodo" class="chart-row"><span>{{ item.periodo }}</span><span class="bar-track"><i :style="{ width: `${Math.min(100, Math.max(4, Number(item.confirmado) * 2))}%` }"></i></span><b>{{ item.confirmado }}</b></div></article></section>
          <p class="muted">Datos obtenidos de la base de datos · Actualizado {{ stats.metricas_actualizadas }}</p>
        </template>
        <section class="card"><h2>{{ tab === 'abogados' ? 'Gestión de abogados' : 'Abogados pendientes de revisión' }}</h2><form class="admin-filters" @submit.prevent="filtrarAdmin"><input v-model="adminFilter.q" placeholder="Nombre, correo, matrícula o ciudad"><select v-model="adminFilter.estado"><option value="">Todos los estados</option><option value="pendiente">Pendiente</option><option value="aprobado">Aprobado</option><option value="rechazado">Rechazado</option></select><button>Buscar</button></form><p v-if="!lawyers.length" class="muted">No hay perfiles de abogado.</p><p v-for="a in lawyers" :key="a.id_abogado" class="row"><span><b>{{ a.nombre }} {{ a.apellido }}</b><small>{{ a.correo }} · {{ a.ciudad }} · Matrícula {{ a.numero_matricula }} · {{ a.especialidades?.join(', ') || 'Sin especialidad' }} · {{ a.estado_aprobacion }} · Cuenta {{ a.estado_usuario }}</small></span><span class="actions"><button class="secondary" @click="verAbogado(a)">Ficha</button><button class="secondary" @click="verDocumentos(a)">Documentos</button><template v-if="a.estado_aprobacion !== 'aprobado'"><button @click="decidirAbogado(a, 'aprobado')">{{ a.estado_aprobacion === 'rechazado' ? 'Aprobar nuevamente' : 'Aprobar' }}</button><button class="secondary" @click="decidirAbogado(a, 'rechazado')">Rechazar</button></template><button class="secondary" @click="cambiarEstadoAbogado(a)">{{ a.estado_usuario === 'activo' ? 'Deshabilitar' : 'Habilitar' }}</button></span></p></section>
        <section v-if="lawyerDetail" class="card"><button class="secondary" @click="lawyerDetail=null">Cerrar ficha</button><h2>{{ lawyerDetail.nombre }} {{ lawyerDetail.apellido }}</h2><p>{{ lawyerDetail.correo }} · {{ lawyerDetail.telefono_profesional || 'Sin teléfono profesional' }} · {{ lawyerDetail.ciudad || 'Sin ciudad' }} · Matrícula {{ lawyerDetail.numero_matricula || '—' }} · Verificación {{ lawyerDetail.estado_aprobacion }} · Cuenta {{ lawyerDetail.estado_usuario }}</p><p>{{ lawyerDetail.descripcion || 'Sin descripción profesional' }} · Experiencia: {{ lawyerDetail.experiencia_anios ?? 0 }} años</p><p>Especialidades: {{ lawyerDetail.especialidades.map(x=>x.nombre).join(', ') || 'Sin especialidades' }}</p><h3>Servicios y solicitudes</h3><p v-for="item in lawyerDetail.solicitudes" :key="item.id_solicitud" class="row"><span>#{{ item.id_solicitud }} · {{ item.servicio }} · {{ item.estado }} · Bs {{ item.monto_acordado || 'pendiente' }}</span><button class="secondary" @click="abrirCasoAdmin(item.id_solicitud)">Abrir caso y chat</button></p><h3>Reseñas</h3><p v-for="item in lawyerDetail.resenas" :key="item.id_resena" class="row">{{ item.calificacion }}/5 · {{ item.comentario }}</p></section>
        <section v-if="selectedLawyer" class="card"><h2>Documentos de {{ selectedLawyer.nombre }} {{ selectedLawyer.apellido }}</h2><p class="muted">El acceso al archivo se registra en auditoría.</p><p v-for="doc in documents" :key="doc.id_documento" class="row"><span>{{ doc.tipo_documento }} · {{ doc.nombre_archivo }}<small>{{ doc.estado_revision }} · {{ doc.fecha_subida }}</small></span><span class="actions"><a :href="`${doc.url}?motivo=${encodeURIComponent('Revisión administrativa del documento profesional')}`" target="_blank" rel="noopener">Previsualizar</a><button @click="revisarDocumento(doc,'aprobado')">Aprobar</button><button class="secondary" @click="revisarDocumento(doc,'rechazado')">Rechazar</button></span></p><p v-if="!documents.length" class="muted">No hay documentos cargados.</p></section>
      </template>
      <template v-else-if="tab === 'inicio'"><section class="welcome"><div class="welcome-icon">LC</div><div><h2>Bienvenido, {{ user }}</h2><p>{{ role === 'abogado' ? 'Gestiona tus servicios, solicitudes y casos desde este espacio.' : 'Encuentra servicios y mantén tus solicitudes organizadas.' }}</p></div></section><section class="stats"><article><b>{{ requests.length }}</b><span>Solicitudes</span></article><article v-if="role === 'abogado'"><b>{{ services.length }}</b><span>Servicios</span></article><article v-if="role === 'cliente'"><b>{{ requests.filter(r => r.estado === 'aceptada').length }}</b><span>Casos activos</span></article></section><section class="card"><h2>Actividad reciente</h2><p v-if="!requests.length" class="muted">Todavía no hay solicitudes.</p><p v-for="r in requests.slice(0, 5)" :key="r.id_solicitud" class="row"><span>#{{ r.id_solicitud }} · {{ r.servicio }}<small>{{ r.estado }} · {{ r.fecha_solicitud }}</small></span><button v-if="r.estado === 'aceptada'" @click="abrirCaso(r)">Abrir caso</button></p></section></template>
      <template v-else-if="tab === 'servicios' && role === 'cliente'"><p class="muted">Servicios activos de abogados aprobados.</p><section class="cards"><article v-for="s in services" :key="s.id_servicio" class="card"><h2>{{ s.titulo }}</h2><p>{{ s.descripcion }}</p><p class="muted">{{ s.nombre }} {{ s.apellido }} · {{ s.ciudad || 'Bolivia' }}</p><b>{{ s.precio_referencial ? `Desde Bs ${s.precio_referencial}` : 'Precio a convenir' }}</b><button @click="solicitar(s)">Solicitar servicio</button></article><p v-if="!services.length" class="muted">No hay servicios publicados.</p></section></template>
      <template v-else-if="tab === 'perfil' && role === 'cliente'"><section class="card"><h2>Mis datos personales</h2><p class="muted">Esta información solo aparece en tu cuenta y en las solicitudes que compartes con un abogado.</p><form class="form-grid" @submit.prevent="guardarPerfilCliente"><label>Nombre<input v-model="clientProfile.nombre" maxlength="100" autocomplete="given-name" required></label><label>Apellido<input v-model="clientProfile.apellido" maxlength="100" autocomplete="family-name" required></label><label>Correo electrónico<input v-model="clientProfile.correo" type="email" maxlength="150" autocomplete="email" required></label><label>Teléfono<input v-model="clientProfile.telefono" maxlength="20" autocomplete="tel"></label><label class="wide">Dirección<input v-model="clientProfile.direccion" maxlength="200" autocomplete="street-address"></label><button>Guardar cambios</button></form></section></template>
      <template v-else-if="tab === 'servicios' && role === 'abogado'"><section class="card"><h2>Publicar un servicio</h2><form class="form-grid" @submit.prevent="crearServicio"><label>Título<input v-model="profile.titulo" maxlength="150" required></label><label>Precio referencial (Bs)<input v-model="profile.precio_referencial" type="number" min="0" step="0.01"></label><label class="wide">Descripción<textarea v-model="profile.descripcion" maxlength="10000" required></textarea></label><button>Guardar servicio</button></form></section><section class="cards"><article v-for="s in services" :key="s.id_servicio" class="card"><template v-if="editingServiceId === s.id_servicio"><h2>Editar servicio</h2><form class="form-grid" @submit.prevent="actualizarServicio(s)"><label>Título<input v-model="s.titulo" maxlength="150" required></label><label>Precio referencial (Bs)<input v-model="s.precio_referencial" type="number" min="0" step="0.01"></label><label class="wide">Descripción<textarea v-model="s.descripcion" maxlength="10000" required></textarea></label><button>Guardar edición</button><button type="button" class="secondary" @click="editingServiceId = null">Cancelar</button></form></template><template v-else><h2>{{ s.titulo }}</h2><p>{{ s.descripcion }}</p><p class="muted">{{ s.estado }} · {{ s.precio_referencial ? `Bs ${s.precio_referencial}` : 'Precio a convenir' }}</p><div class="actions"><button class="secondary" @click="editingServiceId = s.id_servicio">Editar</button><button @click="actualizarServicio(s, s.estado === 'activo' ? 'inactivo' : 'activo')">{{ s.estado === 'activo' ? 'Desactivar' : 'Activar' }}</button></div></template></article><p v-if="!services.length" class="muted">Aún no publicaste servicios. La publicación requiere aprobación.</p></section></template>
      <template v-else-if="tab === 'perfil' && role === 'abogado'"><section class="card"><h2>Mi perfil profesional</h2><p>Estado de aprobación: <b>{{ lawyerProfile.estado_aprobacion }}</b></p><form class="form-grid" @submit.prevent="guardarPerfil"><label>Matrícula<input v-model="lawyerProfile.numero_matricula" maxlength="100" required></label><label>Ciudad<input v-model="lawyerProfile.ciudad" maxlength="100" required></label><label>Años de experiencia<input v-model="lawyerProfile.experiencia_anios" type="number" min="0" max="80" required></label><label>Teléfono profesional<input v-model="lawyerProfile.telefono_profesional" maxlength="20"></label><label class="wide">Descripción<textarea v-model="lawyerProfile.descripcion" maxlength="10000"></textarea></label><fieldset class="wide specialty-options"><legend>Especialidades profesionales</legend><label v-for="specialty in specialtyOptions" :key="specialty.id_especialidad"><input v-model="lawyerProfile.especialidades" type="checkbox" :value="Number(specialty.id_especialidad)">{{ specialty.nombre }}</label><p v-if="!specialtyOptions.length" class="muted">No hay especialidades activas disponibles.</p></fieldset><button>Guardar perfil</button></form></section><section class="card"><h2>Documentación profesional</h2><p class="muted">Los documentos enviados quedan privados y disponibles para revisión administrativa.</p><form class="send" @submit.prevent="subirDocumento"><select id="tipo-documento"><option>Matrícula</option><option>Identidad</option><option>Título profesional</option><option>Otro</option></select><input id="documento-profesional" type="file" accept="application/pdf,image/jpeg,image/png" required><button>Enviar a revisión</button></form><p v-for="doc in documents" :key="doc.id_documento" class="row"><span>{{ doc.tipo_documento }} · {{ doc.nombre_archivo }}<small>{{ doc.estado_revision }} · {{ doc.fecha_subida }}</small></span><a :href="doc.url" target="_blank" rel="noopener">Abrir documento privado</a></p><p v-if="!documents.length" class="muted">Aún no hay documentos cargados.</p></section></template>
      <template v-else-if="tab === 'solicitudes'"><section class="card"><h2>{{ role === 'abogado' ? 'Solicitudes recibidas' : 'Historial de solicitudes' }}</h2><label class="filter-label">Filtrar por estado<select v-model="requestFilter"><option value="">Todos</option><option value="pendiente">Pendientes</option><option value="aceptada">Aceptadas</option><option value="rechazada">Rechazadas</option><option value="finalizada">Finalizadas</option></select></label><p v-if="!requests.length" class="muted">No hay solicitudes todavía.</p><p v-else-if="!requests.filter(r => !requestFilter || r.estado === requestFilter).length" class="muted">No hay solicitudes con ese estado.</p><article v-for="r in requests.filter(r => !requestFilter || r.estado === requestFilter)" :key="r.id_solicitud" class="request"><div><b>#{{ r.id_solicitud }} · {{ r.servicio }}</b><small>{{ role === 'abogado' ? `Cliente: ${r.cliente}` : `Abogado: ${r.abogado}` }} · {{ r.fecha_solicitud }}</small><p>{{ r.mensaje }}</p><small v-if="r.monto_acordado">Monto acordado: Bs {{ r.monto_acordado }}</small><span class="status">{{ r.estado }}</span></div><div class="actions"><template v-if="role === 'abogado' && r.estado === 'pendiente'"><button @click="estadoSolicitud(r.id_solicitud, 'aceptada')">Aceptar</button><button class="secondary" @click="estadoSolicitud(r.id_solicitud, 'rechazada')">Rechazar</button></template><button v-if="role === 'abogado' && r.estado === 'aceptada'" @click="abrirCaso(r)">Gestionar caso</button><button v-if="role === 'cliente' && ['aceptada','finalizada'].includes(r.estado)" @click="abrirCaso(r)">Abrir caso</button><form v-if="role === 'cliente' && r.estado === 'finalizada' && !r.id_resena" @submit.prevent="enviarResena(r.id_solicitud, $event.target)"><select name="calificacion"><option v-for="n in 5" :value="n" :key="n">{{ n }} estrellas</option></select><input name="comentario" placeholder="Reseña breve"><button>Enviar reseña</button></form><p v-else-if="role === 'cliente' && r.estado === 'finalizada' && r.id_resena" class="muted">Ya enviaste una reseña para este caso.</p></div></article></section></template>
      <template v-else-if="tab === 'caso'"><button class="back" @click="tab='solicitudes'; clearInterval(casePoller)">← Volver a solicitudes</button><button v-if="role === 'abogado' && !caseFinalized" @click="estadoSolicitud(caseId, 'finalizada')">Finalizar servicio</button><div class="case-grid"><section class="card"><div class="chat-heading"><h2>Chat del caso <span v-if="unreadMessages" class="status">{{ unreadMessages }} sin leer</span></h2><span v-if="!caseFinalized && callsAvailable && !activeCall && !incomingCall" class="actions"><button @click="iniciarLlamada(null, 'audio')">☎ Llamada de voz</button><button class="secondary" @click="iniciarLlamada(null, 'video')">▣ Videollamada</button></span></div><p v-if="callsAvailabilityKnown && !callsAvailable" class="muted">Las llamadas estarán disponibles cuando se habilite la migración incremental de llamadas en la base de datos.</p><div v-if="chatError" class="alert error">{{ chatError }} <button class="secondary" @click="reintentarChat">Reintentar</button></div><div class="messages"><article v-for="m in messages" :key="m.id_mensaje" :class="{ mine: Number(m.id_remitente) === currentUserId }"><small>{{ m.nombre }} {{ m.apellido }} · {{ m.fecha_envio }}</small><p v-if="m.contenido">{{ m.contenido }}</p><a v-if="m.tipo === 'imagen'" class="message-attachment" :href="`/api/casos/${caseId}/mensajes/${m.id_mensaje}/archivo`" target="_blank" rel="noopener"><img class="chat-image" :src="`/api/casos/${caseId}/mensajes/${m.id_mensaje}/archivo`" :alt="m.nombre_archivo || 'Imagen adjunta'"><span>{{ m.nombre_archivo || 'Ver imagen' }}</span></a><a v-if="m.tipo === 'documento'" class="message-attachment" :href="`/api/casos/${caseId}/mensajes/${m.id_mensaje}/archivo`">📎 {{ m.nombre_archivo || 'Descargar documento' }} · Descargar</a><small v-if="Number(m.id_remitente) === currentUserId" class="message-status">{{ m.leido_at ? 'Leído' : 'Enviado' }}</small></article><p v-if="!messages.length" class="muted">Inicia la conversación del caso.</p></div><section v-if="callHistory.length" class="call-history"><h3>Historial de llamadas</h3><article v-for="call in callHistory" :key="call.id_llamada"><span><b>{{ Number(call.id_iniciador) === currentUserId ? `${call.receptor_nombre} ${call.receptor_apellido}` : `${call.iniciador_nombre} ${call.iniciador_apellido}` }}</b><small>{{ call.medio === 'video' ? 'Videollamada' : 'Llamada de voz' }} · {{ callHistoryLabel(call.estado) }} · {{ formatCallDate(call.iniciada_at) }}<template v-if="call.duracion_segundos"> · {{ formatSeconds(call.duracion_segundos) }}</template></small></span><span class="status">{{ callHistoryLabel(call.estado) }}</span></article></section><p v-if="caseFinalized" class="muted">Caso finalizado: el historial se conserva en modo de solo lectura.</p><form v-else @submit.prevent="enviarMensaje" class="send chat-send"><input v-model="chat.contenido" placeholder="Escribe un mensaje" maxlength="5000"><input type="file" accept=".pdf,.doc,.docx,image/jpeg,image/png,image/webp" @change="chat.archivo=$event.target.files[0]"><small>PDF, Word o imágenes · Máximo 10 MB</small><button :disabled="sendingMessage">{{ sendingMessage ? 'Enviando…' : 'Enviar' }}</button></form></section><section class="card"><h2>Precio y pagos</h2><template v-if="role === 'abogado' && !caseFinalized"><form @submit.prevent="guardarMonto" class="send"><input v-model="chat.monto_acordado" type="number" min="0.01" step="0.01" placeholder="Monto acordado en Bs"><button>Guardar</button></form><form @submit.prevent="subirQr" class="send"><input type="file" accept="image/png,image/jpeg,image/webp" @change="chat.qr=$event.target.files[0]"><button>Subir QR</button></form></template><img v-if="role === 'cliente'" class="qr" :src="`/api/casos/${caseId}/qr`" alt="QR bancario del abogado" @error="$event.target.hidden=true"><p v-if="payments">Acordado: {{ payments.monto_acordado ? `Bs ${payments.monto_acordado}` : 'Pendiente' }}<br>Pagado: Bs {{ payments.pagado }}<br>Saldo: {{ payments.saldo === null ? 'Pendiente de acuerdo' : `Bs ${payments.saldo}` }}</p><form v-if="role === 'cliente' && !caseFinalized" @submit.prevent="registrarPago" class="form-grid"><label>Monto del adelanto<input v-model="chat.monto" type="number" min="0.01" step="0.01" required></label><label>Comprobante<input type="file" accept="image/png,image/jpeg,image/webp,application/pdf" @change="chat.comprobante=$event.target.files[0]" required></label><label class="wide">Referencia<input v-model="chat.referencia"></label><button>Enviar comprobante</button></form><article v-for="p in payments?.pagos ?? []" :key="p.id_pago" class="row"><span>Bs {{ p.monto }} · {{ p.estado }} <a :href="p.comprobante_url" target="_blank" rel="noopener">Comprobante</a></span><span v-if="role === 'abogado' && !caseFinalized && p.estado === 'pendiente'" class="actions"><button @click="revisarPago(p,'confirmado')">Aprobar comprobante</button><button class="secondary" @click="revisarPago(p,'rechazado')">Rechazar</button></span></article></section></div></template>
      <template v-else-if="tab === 'avisos'"><section class="card"><div class="notification-heading"><h2>Notificaciones <span class="status">{{ notificationCount }} sin leer</span></h2><button v-if="notificationCount" class="secondary" @click="marcarTodasLeidas">Marcar todas como leídas</button></div><div v-if="notificationError" class="alert error">{{ notificationError }} <button class="secondary" @click="cargarNotificaciones">Reintentar</button></div><p v-if="!notifications.length && !notificationError" class="muted">No hay notificaciones disponibles.</p><article v-for="n in notifications" :key="n.id_notificacion" class="row notification-row"><a class="notification-link" :class="{ unread: !n.leido_at }" :href="n.url || '#avisos'" :aria-label="`${n.mensaje}. Abrir destino`" @click.prevent="abrirNotificacion(n)"><span>{{ n.mensaje }}<small>{{ n.fecha_creacion }}</small></span><span v-if="!n.leido_at" class="status">Nueva</span><span class="notification-action">Abrir →</span></a></article></section></template>
      <section v-if="tab === 'clientes' && role === 'administrador'" class="card"><h2>Gestión de clientes</h2><form class="admin-filters" @submit.prevent="filtrarAdmin"><input v-model="adminFilter.q" placeholder="Buscar nombre o correo"><select v-model="adminFilter.estado"><option value="">Todos los estados</option><option value="activo">Activo</option><option value="inactivo">Inactivo</option></select><button>Buscar</button></form><p v-if="!clients.length" class="muted">No hay clientes.</p><p v-for="client in clients" :key="client.id_usuario" class="row"><span><b>{{ client.nombre }} {{ client.apellido }}</b><small>{{ client.correo }} · {{ client.estado }} · {{ client.fecha_registro }}</small></span><span class="actions"><button class="secondary" @click="verCliente(client)">Consultar ficha</button><button class="secondary" @click="cambiarUsuario(client)">{{ client.estado === 'activo' ? 'Deshabilitar' : 'Habilitar' }}</button></span></p><section v-if="clientDetail" class="detail-panel"><button class="secondary" @click="clientDetail=null">Cerrar ficha</button><h3>{{ clientDetail.nombre }} {{ clientDetail.apellido }}</h3><p>{{ clientDetail.correo }} · {{ clientDetail.telefono || 'Sin teléfono' }} · {{ clientDetail.direccion || 'Sin dirección registrada' }} · {{ clientDetail.estado }}</p><h4>Solicitudes y pagos</h4><p v-for="item in clientDetail.solicitudes" :key="item.id_solicitud" class="row"><span>#{{ item.id_solicitud }} · {{ item.servicio }} · {{ item.estado }} · Abogado: {{ item.abogado_nombre }} {{ item.abogado_apellido }}</span><button class="secondary" @click="abrirCasoAdmin(item.id_solicitud)">Abrir caso y chat</button></p><p v-for="payment in clientDetail.pagos" :key="payment.id_pago" class="row">Pago #{{ payment.id_pago }} · caso #{{ payment.id_solicitud }} · Bs {{ payment.monto }} · {{ payment.estado }} · {{ payment.fecha_pago }}</p></section></section>
      <section v-if="tab === 'servicios' && role === 'administrador'" class="card"><h2>Servicios registrados</h2><form class="admin-filters" @submit.prevent="filtrarAdmin"><input v-model="adminFilter.q" placeholder="Servicio o abogado"><select v-model="adminFilter.estado"><option value="">Todos los estados</option><option value="activo">Activo</option><option value="inactivo">Inactivo</option></select><select v-model="adminFilter.abogado"><option value="">Todos los abogados</option><option v-for="item in stats?.abogados_disponibles ?? []" :key="item.id_abogado" :value="item.id_abogado">{{ item.nombre }} {{ item.apellido }}</option></select><select v-model="adminFilter.especialidad"><option value="">Todas las especialidades</option><option v-for="item in stats?.especialidades_disponibles ?? []" :key="item.id_especialidad" :value="item.id_especialidad">{{ item.nombre }}</option></select><button>Buscar</button></form><article v-for="s in services" :key="s.id_servicio" class="row"><span><b>{{ s.titulo }}</b><small>{{ s.nombre }} {{ s.apellido }} · Perfil {{ s.estado_aprobacion }} · Bs {{ s.precio_referencial || 'a convenir' }} · {{ s.fecha_publicacion }}</small><span>{{ s.descripcion }}</span></span><span class="actions"><span class="status">{{ s.estado }}</span><button class="secondary" @click="cambiarServicioAdmin(s)">{{ s.estado === 'activo' ? 'Desactivar' : 'Activar' }}</button></span></article><p v-if="!services.length" class="muted">No hay servicios para mostrar.</p></section>
      <section v-if="tab === 'solicitudes' && role === 'administrador'" class="card"><h2>Supervisión de solicitudes y trabajos</h2><form class="admin-filters" @submit.prevent="filtrarAdmin"><input v-model="adminFilter.q" placeholder="Caso, cliente o abogado"><select v-model="adminFilter.estado"><option value="">Todos los estados</option><option value="pendiente">Pendiente</option><option value="aceptada">Aceptada</option><option value="rechazada">Rechazada</option><option value="finalizada">Finalizada</option><option value="cancelada">Cancelada</option></select><input v-model="adminFilter.desde" type="date"><input v-model="adminFilter.hasta" type="date"><button>Filtrar</button></form><p v-for="r in adminRequests" :key="r.id_solicitud" class="row"><span><b>#{{ r.id_solicitud }} · {{ r.servicio }}</b><small>Cliente: {{ r.cliente_nombre }} {{ r.cliente_apellido }} · Abogado: {{ r.abogado_nombre }} {{ r.abogado_apellido }} · {{ r.fecha_solicitud }} · Monto Bs {{ r.monto_acordado || 'pendiente' }}</small></span><span class="actions"><span class="status">{{ r.estado }}</span><button class="secondary" @click="verSolicitud(r)">Ficha y pagos</button></span></p><section v-if="requestDetail" class="detail-panel"><button class="secondary" @click="requestDetail=null; adminConversation=null; adminCaseCalls=null">Cerrar ficha</button><h3>Caso #{{ requestDetail.solicitud.id_solicitud }} · {{ requestDetail.solicitud.servicio }}</h3><p>Cliente: {{ requestDetail.solicitud.cliente_nombre }} {{ requestDetail.solicitud.cliente_apellido }} · {{ requestDetail.solicitud.cliente_correo }} · {{ requestDetail.solicitud.cliente_telefono || 'Sin teléfono' }} · {{ requestDetail.solicitud.cliente_direccion || 'Sin dirección' }}</p><p>Abogado: {{ requestDetail.solicitud.abogado_nombre }} {{ requestDetail.solicitud.abogado_apellido }} · {{ requestDetail.solicitud.abogado_correo }} · {{ requestDetail.solicitud.telefono_profesional || 'Sin teléfono profesional' }} · {{ requestDetail.solicitud.abogado_ciudad || 'Ciudad no registrada' }} · Matrícula {{ requestDetail.solicitud.numero_matricula || '—' }}</p><p>Solicitud recibida: {{ requestDetail.solicitud.fecha_solicitud }} · Mensaje inicial: {{ requestDetail.solicitud.mensaje || 'Sin mensaje' }}</p><p>Estado: {{ requestDetail.solicitud.estado }} · Acordado: Bs {{ requestDetail.solicitud.monto_acordado || 'pendiente' }} · Confirmado: Bs {{ requestDetail.pagado }} · Saldo: Bs {{ requestDetail.saldo ?? 'sin acuerdo' }}</p><div class="actions"><button class="secondary" @click="verConversacionAdmin">Ver conversación privada</button><button class="secondary" @click="verLlamadasCasoAdmin">Historial de llamadas</button><button v-if="requestDetail.solicitud.estado === 'pendiente'" @click="actualizarEstadoSolicitudAdmin('aceptada')">Aceptar solicitud</button><button v-if="requestDetail.solicitud.estado === 'pendiente'" class="secondary" @click="actualizarEstadoSolicitudAdmin('rechazada')">Rechazar solicitud</button><button v-if="requestDetail.solicitud.estado === 'aceptada'" class="secondary" @click="actualizarEstadoSolicitudAdmin('finalizada')">Finalizar caso</button><button v-if="['pendiente','aceptada'].includes(requestDetail.solicitud.estado)" class="secondary" @click="actualizarEstadoSolicitudAdmin('cancelada')">Cancelar trabajo</button></div><p class="muted">El acceso a conversaciones, archivos e historial de llamadas queda auditado con fecha, administrador y motivo. El audio de llamadas no se graba.</p><p v-for="pay in requestDetail.pagos" :key="pay.id_pago" class="row">Pago #{{ pay.id_pago }} · Bs {{ pay.monto }} · {{ pay.estado }} · {{ pay.fecha_pago }}</p><section v-if="adminConversation" class="detail-panel"><h4>Conversación · solo lectura</h4><p v-if="!adminConversation.length" class="muted">Este caso no tiene mensajes.</p><article v-for="message in adminConversation" :key="message.id_mensaje" class="row"><span><b>{{ message.nombre }} {{ message.apellido }} · {{ message.fecha_envio }} · {{ message.leido_at ? 'Leído' : 'No leído' }}</b><small>{{ message.tipo }}</small><span>{{ message.contenido }}</span></span><a v-if="message.archivo_url" :href="message.archivo_url" target="_blank" rel="noopener">Abrir archivo</a></article></section><section v-if="adminCaseCalls" class="detail-panel"><h4>Historial de llamadas · metadatos</h4><p v-if="!adminCaseCalls.length" class="muted">No hay llamadas registradas.</p><p v-for="call in adminCaseCalls" :key="call.id_llamada" class="row"><span>{{ call.medio === 'video' ? 'Videollamada' : 'Llamada de voz' }} #{{ call.id_llamada }} · {{ call.estado }} · {{ call.iniciador_nombre }} {{ call.iniciador_apellido }} → {{ call.receptor_nombre }} {{ call.receptor_apellido }}<small>Iniciada {{ call.iniciada_at }} · Aceptada {{ call.aceptada_at || '—' }} · Conectada {{ call.conectada_at || '—' }} · Finalizada {{ call.finalizada_at || '—' }} · Duración {{ call.duracion_segundos }} s. No se grabó audio.</small></span></p></section></section><p v-if="!adminRequests.length" class="muted">No hay solicitudes.</p></section>
      <section v-if="tab === 'pagos' && role === 'administrador'" class="card"><h2>Pagos y comprobantes · revisión manual</h2><p class="muted">LegalConecta no verifica transferencias bancarias automáticamente. Los comprobantes son datos privados de los participantes.</p><div v-if="adminPaymentSummary" class="admin-payment-summary"><article><b>{{ adminPaymentSummary.total }}</b><span>Pagos registrados</span></article><article><b>{{ adminPaymentSummary.pendientes }}</b><span>Pendientes</span></article><article><b>{{ adminPaymentSummary.confirmados }}</b><span>Confirmados</span></article><article><b>{{ adminPaymentSummary.rechazados }}</b><span>Rechazados</span></article><article><b>Bs {{ Number(adminPaymentSummary.importe_confirmado || 0).toFixed(2) }}</b><span>Importe confirmado</span></article></div><form class="admin-filters" @submit.prevent="filtrarAdmin"><input v-model="adminFilter.q" placeholder="Cliente, abogado, referencia o servicio"><select v-model="adminFilter.estado"><option value="">Todos</option><option value="pendiente">Pendiente</option><option value="confirmado">Confirmado</option><option value="rechazado">Rechazado</option></select><input v-model="adminFilter.desde" type="date"><input v-model="adminFilter.hasta" type="date"><button>Filtrar</button></form><p v-for="pay in adminPayments" :key="pay.id_pago" class="row"><span><b>Pago #{{ pay.id_pago }} · Bs {{ pay.monto }} · {{ pay.estado }}</b><small>Cliente {{ pay.cliente_nombre || 'No disponible' }} {{ pay.cliente_apellido || '' }} · Abogado {{ pay.abogado_nombre || 'No disponible' }} {{ pay.abogado_apellido || '' }} · Caso #{{ pay.id_solicitud || '—' }} · {{ pay.servicio || 'Servicio no disponible' }} · {{ pay.fecha_pago }}</small></span><a :href="pay.comprobante_url" target="_blank" rel="noopener">Ver comprobante</a></p><p v-if="!adminPayments.length" class="muted">{{ adminPaymentSummary?.total ? 'No hay pagos con estos filtros.' : 'Todavía no hay pagos registrados.' }}</p></section>
      <section v-if="tab === 'chats' && role === 'administrador'" class="card"><h2>Conversaciones de casos</h2><p class="muted">La lista muestra datos de actividad. Para abrir mensajes o archivos privados, indica un motivo; el acceso queda registrado en auditoría.</p><form class="admin-filters" @submit.prevent="filtrarAdmin"><input v-model="adminFilter.q" placeholder="Caso, cliente, abogado o servicio"><select v-model="adminFilter.estado"><option value="">Todos los estados del caso</option><option value="pendiente">Pendiente</option><option value="aceptada">Aceptada</option><option value="rechazada">Rechazada</option><option value="finalizada">Finalizada</option><option value="cancelada">Cancelada</option></select><button>Buscar</button></form><p v-if="!adminChats.length" class="muted">No hay conversaciones que coincidan con estos filtros.</p><article v-for="chatItem in adminChats" :key="chatItem.id_solicitud" class="row"><span><b>Caso #{{ chatItem.id_solicitud }} · {{ chatItem.servicio }}</b><small>{{ chatItem.cliente_nombre }} {{ chatItem.cliente_apellido }} ↔ {{ chatItem.abogado_nombre }} {{ chatItem.abogado_apellido }} · {{ chatItem.estado }} · {{ chatItem.total_mensajes }} mensajes · Último mensaje: {{ chatItem.ultimo_mensaje_at }}</small></span><button class="secondary" @click="verChatAdmin(chatItem)">Consultar conversación</button></article><section v-if="selectedAdminChat" class="detail-panel"><div class="section-heading"><h3>Chat del caso #{{ selectedAdminChat.id_solicitud }} · solo lectura</h3><button class="secondary" @click="selectedAdminChat=null; adminChatMessages=[]">Cerrar</button></div><p v-if="adminChatBusy" class="muted">Cargando conversación…</p><p v-else-if="!adminChatMessages.length" class="muted">Este caso no tiene mensajes.</p><article v-for="message in adminChatMessages" :key="message.id_mensaje" class="row"><span><b>{{ message.nombre }} {{ message.apellido }} · {{ message.fecha_envio }} · {{ message.leido_at ? 'Leído' : 'No leído' }}</b><small>{{ message.tipo }}</small><span>{{ message.contenido }}</span></span><a v-if="message.archivo_url" :href="message.archivo_url" target="_blank" rel="noopener">Abrir archivo autorizado</a></article></section></section>
      <section v-if="tab === 'resenas' && role === 'administrador'" class="card"><h2>Moderación de reseñas</h2><p class="muted">Las reseñas ocultas dejan de aparecer en los perfiles públicos. Cada acción requiere motivo y queda registrada.</p><form class="admin-filters" @submit.prevent="filtrarAdmin"><input v-model="adminFilter.q" placeholder="Filtrar por cliente o abogado"><select v-model="adminFilter.calificacion"><option value="">Todas las calificaciones</option><option v-for="n in 5" :key="n" :value="n">{{ n }} estrellas</option></select><select v-model="adminFilter.estado"><option value="">Visibles y ocultas</option><option value="visible">Visible</option><option value="oculta">Oculta</option></select><button>Filtrar</button></form><p v-for="r in reviews" :key="r.id_resena" class="row"><span><b>{{ r.cliente_nombre }} {{ r.cliente_apellido }} · {{ r.calificacion }}/5</b><small>{{ r.servicio }} · {{ r.fecha_resena }} · {{ r.estado_moderacion }}</small><span v-if="r.comentario">{{ r.comentario }}</span></span><button class="secondary" @click="moderarResena(r)">{{ r.estado_moderacion === 'visible' ? 'Ocultar' : 'Restaurar' }}</button></p><p v-if="!reviews.length" class="muted">No hay reseñas.</p></section>
      <section v-if="tab === 'auditoria' && role === 'administrador'" class="card"><h2>Historial de acciones administrativas</h2><form class="admin-filters" @submit.prevent="filtrarAdmin"><input v-model="adminFilter.q" placeholder="Administrador, acción o entidad"><select v-model="adminFilter.estado"><option value="">Todas las acciones</option><option value="aprobar">Aprobar</option><option value="rechazar">Rechazar</option><option value="habilitar">Habilitar</option><option value="deshabilitar">Deshabilitar</option><option value="eliminar">Moderación</option></select><input v-model="adminFilter.desde" type="date"><input v-model="adminFilter.hasta" type="date"><button>Filtrar</button></form><p v-for="item in adminAudit" :key="item.id_accion" class="row"><span><b>{{ item.tipo_accion }} · {{ item.entidad_tipo || item.descripcion }} #{{ item.entidad_id || '' }}</b><small>{{ item.administrador_nombre }} {{ item.administrador_apellido }} · {{ item.fecha_accion }} · {{ item.estado_anterior || '—' }} → {{ item.estado_nuevo || '—' }}<template v-if="item.motivo"> · Motivo: {{ item.motivo }}</template></small></span></p><p v-if="!adminAudit.length" class="muted">No hay acciones registradas.</p></section>
      <nav v-if="role === 'administrador' && ['abogados','clientes','servicios','solicitudes','chats','pagos','resenas','auditoria'].includes(tab) && adminLastPage > 1" class="admin-pagination" aria-label="Paginación administrativa"><button class="secondary" :disabled="adminPage <= 1" @click="cambiarPaginaAdmin(-1)">Anterior</button><span>Página {{ adminPage }} de {{ adminLastPage }}</span><button class="secondary" :disabled="adminPage >= adminLastPage" @click="cambiarPaginaAdmin(1)">Siguiente</button></nav>
      </template>
      <section v-if="incomingCall" class="voice-call-overlay" role="dialog" aria-modal="true" aria-label="Llamada entrante"><div class="voice-call-card"><span class="voice-call-icon">☎</span><p class="eyebrow">{{ incomingCall.medio === 'video' ? 'Videollamada entrante' : 'Llamada de voz entrante' }}</p><h2>{{ incomingCall.iniciador_nombre }} {{ incomingCall.iniciador_apellido }}</h2><p>{{ incomingCall.id_cita ? `Cita #${incomingCall.id_cita}` : `Solicitud #${incomingCall.id_solicitud}` }}</p><div class="actions"><button @click="aceptarLlamada">Aceptar llamada</button><button class="secondary" @click="rechazarLlamada">Rechazar</button></div></div></section>
      <section v-if="activeCall" class="voice-call-overlay" role="dialog" aria-modal="true" aria-label="Llamada en curso"><div class="voice-call-card"><span class="voice-call-icon">☎</span><p class="eyebrow">{{ activeCall.medio === 'video' ? 'Videollamada' : 'Llamada de voz' }}</p><h2>{{ callStateLabel }}</h2><p>{{ activeCallContact }}</p><p v-if="callState === 'connected'">{{ formattedCallDuration }}</p><p v-else-if="callState === 'ringing'">Esperando respuesta…</p><p v-if="callError" class="alert error">{{ callError }}</p><div v-if="activeCall.medio === 'video'" class="video-call-preview"><video ref="localVideo" autoplay playsinline muted aria-label="Tu cámara"></video><video ref="remoteVideo" autoplay playsinline aria-label="Video de la otra persona"></video></div><audio ref="remoteAudio" autoplay playsinline controls></audio><button v-if="callState === 'connected' || remoteAudioReady || audioPlaybackError" class="secondary" @click="reanudarAudio">Activar audio</button><div class="actions"><button v-if="callState === 'ringing'" class="secondary" @click="cancelarLlamada">Cancelar llamada</button><template v-else><button class="secondary" @click="toggleMicrophone">{{ microphoneMuted ? 'Activar micrófono' : 'Silenciar micrófono' }}</button><button v-if="activeCall.medio === 'video'" class="secondary" @click="toggleCamera">{{ cameraMuted ? 'Activar cámara' : 'Apagar cámara' }}</button><button @click="finalizarLlamada">Finalizar llamada</button></template></div></div></section>
    </main>
  </div>
</template>

<style scoped>
.panel-shell{min-height:100vh;background:#f3f6f9;color:#172b4d;display:grid;grid-template-columns:245px 1fr;font-family:Arial,sans-serif}.sidebar{background:#172b4d;color:#fff;padding:27px 18px;display:flex;flex-direction:column;min-height:100vh;box-sizing:border-box}.brand{color:white;font-size:22px;font-weight:800;text-decoration:none}.brand span{color:#d5b77b}.identity{padding:22px 12px;border-bottom:1px solid #ffffff25;font-weight:700}.identity small{display:block;color:#d5b77b;text-transform:capitalize;margin-top:5px}.sidebar nav{display:grid;gap:6px;margin-top:18px}.sidebar button{background:transparent;border:0;color:#dbe3ed;text-align:left;padding:12px;border-radius:8px;cursor:pointer;font-size:14px}.sidebar button.active,.sidebar button:hover{background:#ffffff17;color:white}.side-bottom{margin-top:auto;display:grid;gap:8px}.side-bottom form{margin:0}.side-bottom form button{width:100%}.side-bottom span{float:right;background:#d5b77b;color:#172b4d;border-radius:10px;padding:2px 7px}.content{padding:34px;max-width:1300px;width:100%;box-sizing:border-box;margin:0 auto}.page-head{display:flex;justify-content:space-between;align-items:center;margin-bottom:25px}.page-head h1{font-size:30px;margin:8px 0}.page-head a{color:#536a80}.eyebrow{color:#a57b3a;font-size:11px;font-weight:bold;text-transform:uppercase;letter-spacing:1.5px}.stats{display:grid;grid-template-columns:repeat(auto-fit,minmax(140px,1fr));gap:13px;margin-bottom:20px}.stats article,.card,.welcome{background:#fff;border:1px solid #e2e8ef;border-radius:13px;padding:20px;box-shadow:0 4px 17px #172b4d08}.stats b{font-size:27px;display:block}.stats span,.muted{color:#687b8e;font-size:13px}.card{margin-bottom:18px}.card h2{font-size:18px;margin:0 0 15px}.card p{line-height:1.55}.row{display:flex;justify-content:space-between;align-items:center;gap:15px;border-top:1px solid #edf0f3;padding:13px 0;margin:0}.row:first-of-type{border-top:0}.row small,.request small{display:block;color:#687b8e;margin-top:5px}.welcome{display:flex;gap:18px;align-items:center;margin-bottom:19px}.welcome h2{margin:0}.welcome-icon{background:#172b4d;color:#d5b77b;border-radius:12px;padding:14px;font-weight:bold}.welcome p{color:#687b8e;margin-bottom:0}.actions{display:flex;gap:7px;flex-wrap:wrap}button{border:0;background:#172b4d;color:#fff;border-radius:7px;padding:10px 13px;cursor:pointer;font-weight:700}.secondary,.back{background:#edf1f5;color:#344b64}.form-grid{display:grid;grid-template-columns:1fr 1fr;gap:13px}.form-grid label{display:grid;gap:6px;font-size:13px;font-weight:700}.form-grid input,.form-grid textarea,.send input,.request select{box-sizing:border-box;width:100%;padding:10px;border:1px solid #d8e0e8;border-radius:7px;font:inherit}.form-grid textarea{min-height:80px}.form-grid .wide{grid-column:1/-1}.cards{display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:14px}.cards .card{margin:0}.cards button{margin-top:12px}.request{display:flex;justify-content:space-between;gap:18px;border-top:1px solid #edf0f3;padding:17px 0}.request:first-of-type{border-top:0}.request p{color:#536a80}.request form{display:flex;gap:5px;margin-top:8px}.request form input{min-width:120px;border:1px solid #d8e0e8;border-radius:7px;padding:8px}.status{display:inline-block;background:#f3eddf;color:#856736;border-radius:20px;padding:5px 9px;font-size:12px;text-transform:capitalize}.alert{padding:12px;border-radius:8px;margin-bottom:12px;background:#eaf5ec;color:#275b34}.alert.error{background:#fff0ef;color:#9b3229}.case-grid{display:grid;grid-template-columns:minmax(0,1.2fr) minmax(280px,.8fr);gap:17px}.messages{height:350px;overflow:auto;background:#f6f8fa;padding:12px;border-radius:9px}.messages article{background:#fff;border-radius:8px;padding:10px;margin-bottom:9px;max-width:90%}.messages article.mine{margin-left:auto;background:#edf3fa}.messages small{color:#718198}.messages p{margin:7px 0;white-space:pre-wrap}.messages a{color:#254566}.send{display:flex;gap:8px;margin-top:10px}.send input[type=file]{max-width:170px}.qr{max-width:220px;max-height:220px;object-fit:contain;display:block;margin:12px 0}.back{margin-bottom:12px}@media(max-width:850px){.panel-shell{grid-template-columns:1fr}.sidebar{min-height:auto;padding:14px 17px}.sidebar nav{display:flex;overflow:auto;margin:8px 0}.sidebar nav button{white-space:nowrap}.identity{display:none}.side-bottom{display:flex}.side-bottom form{margin-left:auto}.content{padding:20px}.case-grid{grid-template-columns:1fr}}@media(max-width:540px){.form-grid{grid-template-columns:1fr}.form-grid .wide{grid-column:auto}.request{display:block}.request .actions{margin-top:12px}.page-head{align-items:flex-start}.send{flex-wrap:wrap}.send input[type=file]{max-width:100%}}
.filter-label{display:flex;align-items:center;gap:10px;color:#687b8e;font-size:13px}.filter-label select{padding:8px;border:1px solid #d8e0e8;border-radius:7px}.specialty-options{border:1px solid #d8e0e8;border-radius:8px;padding:12px;display:flex;gap:8px;flex-wrap:wrap}.specialty-options legend{font-weight:700;padding:0 5px}.specialty-options label{display:flex;align-items:center;gap:5px;background:#f6f8fa;border-radius:16px;padding:6px 10px}.specialty-options input{width:auto}.chat-send{align-items:center;flex-wrap:wrap}.chat-send input:first-child{flex:1;min-width:170px}.chat-send small{width:100%;color:#687b8e;font-size:12px}.chat-send button:disabled{opacity:.65;cursor:wait}.chat-image{display:block;max-width:min(280px,100%);max-height:220px;object-fit:contain;border-radius:7px;margin:6px 0}.message-attachment{display:inline-flex;align-items:flex-start;gap:8px;flex-direction:column;margin:5px 0;text-decoration:none}.message-status{display:block;text-align:right;font-size:11px}.notification-heading{display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap}.notification-heading h2{display:flex;align-items:center;gap:8px}.notification-row{padding:0}.notification-link{width:100%;display:flex;align-items:center;justify-content:space-between;gap:12px;background:transparent;color:#172b4d;text-align:left;padding:14px 8px;border-radius:7px}.notification-link:hover,.notification-link.unread{background:#f6f8fa}.notification-link small{display:block;color:#687b8e;margin-top:5px;font-weight:400}.alert.error{display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap}@media(max-width:540px){.chat-send input:first-child{min-width:100%}.notification-link{align-items:flex-start}}.chat-heading{display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap}.chat-heading h2{display:flex;align-items:center;gap:8px}.call-history{border-top:1px solid #e6ebf0;margin:14px 0;padding-top:12px}.call-history h3{font-size:14px;margin:0 0 6px}.call-history article{display:flex;align-items:center;justify-content:space-between;gap:10px;padding:9px 2px;border-bottom:1px solid #edf0f3}.call-history small{display:block;color:#687b8e;margin-top:4px}.voice-call-overlay{position:fixed;inset:0;z-index:20;background:#14264099;display:grid;place-items:center;padding:18px}.voice-call-card{width:min(420px,100%);background:#fff;border-radius:16px;padding:28px;text-align:center;box-shadow:0 16px 50px #14264040}.voice-call-card h2{margin:8px 0}.voice-call-card .actions{justify-content:center;margin-top:18px}.voice-call-card .actions button{flex:1}.voice-call-icon{display:grid;place-items:center;margin:0 auto 12px;width:58px;height:58px;border-radius:50%;background:#172b4d;color:#d5b77b;font-size:26px}.voice-call-card audio{display:none}@media(max-width:540px){.voice-call-card{padding:22px 17px}.call-history article{align-items:flex-start}}</style>

<style scoped>
.admin-filters{display:flex;gap:8px;flex-wrap:wrap;margin:12px 0 16px}.admin-filters input,.admin-filters select{min-width:145px;padding:9px;border:1px solid #d8e0e8;border-radius:7px;font:inherit}.admin-filters input:first-child{flex:1}.admin-charts{grid-template-columns:repeat(auto-fit,minmax(240px,1fr))}.admin-charts h3{font-size:14px;margin:14px 0 4px}.chart-row{display:grid;grid-template-columns:70px 1fr auto;gap:8px;align-items:center;margin:9px 0;font-size:12px}.bar-track{height:9px;background:#edf1f5;border-radius:8px;overflow:hidden}.bar-track i{display:block;height:100%;background:#d5b77b;border-radius:8px}.admin-pagination{display:flex;align-items:center;justify-content:center;gap:12px;margin:16px 0 24px}.admin-pagination button:disabled{opacity:.5;cursor:not-allowed}.detail-panel{margin-top:15px;padding:16px;background:#f6f8fa;border-radius:9px}.detail-panel h3,.detail-panel h4{margin:12px 0 5px}.admin-payment-summary{display:grid;grid-template-columns:repeat(auto-fit,minmax(125px,1fr));gap:9px;margin:14px 0}.admin-payment-summary article{padding:12px;border:1px solid #e2e8ef;border-radius:9px;background:#f6f8fa}.admin-payment-summary b,.admin-payment-summary span{display:block}.admin-payment-summary b{font-size:18px}.admin-payment-summary span{font-size:12px;color:#687b8e;margin-top:4px}@media(max-width:540px){.admin-filters{display:grid;grid-template-columns:1fr}.admin-pagination{justify-content:space-between}}
</style>

<style scoped>
.panel-shell,.content,.sidebar,.card,.request,.case-grid{min-width:0}
.content{overflow-wrap:anywhere}
.page-head{gap:12px;flex-wrap:wrap}
.request>*{min-width:0}
.case-grid .card{overflow:hidden}
.admin-charts,.cards{min-width:0}
.session-notice{max-width:700px;margin:24px auto;padding:20px;line-height:1.55}.session-notice p{margin:10px 0}.notification-link{text-decoration:none}.notification-action{flex:0 0 auto;color:#a57b3a;font-weight:700;white-space:nowrap}.voice-call-card audio{display:block;width:100%;height:40px;margin:12px 0}
.video-call-preview{display:grid;grid-template-columns:1fr 1fr;gap:8px;margin:14px 0}.video-call-preview video{width:100%;aspect-ratio:4/3;object-fit:cover;background:#101a27;border-radius:8px}@media(max-width:520px){.video-call-preview{grid-template-columns:1fr}.video-call-preview video{max-height:34vh}}
@media(max-width:850px){.panel-shell{display:block}.sidebar{width:100%;min-height:auto}.sidebar nav{scrollbar-width:thin}.sidebar nav button{flex:0 0 auto}.content{max-width:none}}
@media(max-width:540px){.content{padding:14px}.page-head h1{font-size:24px}.page-head>a{font-size:13px}.stats{grid-template-columns:repeat(2,minmax(0,1fr))}.stats article,.card,.welcome{padding:15px}.row,.call-history article{align-items:flex-start;flex-wrap:wrap}.row>*{min-width:0;max-width:100%}.request form{flex-wrap:wrap}.request form input{min-width:0;flex:1}.send>*{min-width:0;max-width:100%}.qr{max-width:100%}}
@media(max-width:390px){.content{padding:11px}.stats{gap:8px}.stats article{padding:12px}.stats b{font-size:22px}.sidebar nav button{padding:10px;font-size:13px}.side-bottom{flex-wrap:wrap}.side-bottom form{margin-left:0}}
</style>
