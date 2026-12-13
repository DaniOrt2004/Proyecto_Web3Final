<script setup>
import { onMounted, onUnmounted, ref, watch } from 'vue';

const root = document.getElementById('llamada-global-app');
const role = root?.dataset.role ?? '';
const incomingCall = ref(null);
const error = ref('');
const soundEnabled = ref(false);
let poller = null;
let busy = false;
let audioContext = null;
let ringTimer = null;

async function checkIncoming() {
    if (busy || !['cliente', 'abogado'].includes(role)) return;
    busy = true;
    try {
        const response = await fetch('/api/llamadas/entrantes', { credentials: 'same-origin', headers: { Accept: 'application/json' } });
        const result = await response.json();
        if (!response.ok) throw new Error(result.message || 'No se pudieron revisar las llamadas entrantes.');
        incomingCall.value = result.entrantes?.[0] ?? null;
        error.value = '';
    } catch (exception) {
        error.value = exception.message || 'No se pudo conectar con el servicio de llamadas.';
    } finally { busy = false; }
}

function answer() {
    if (!incomingCall.value) return;
    const destination = role === 'abogado' ? '/panel/abogado' : '/panel/cliente';
    window.location.href = `${destination}?aceptar_llamada=${encodeURIComponent(incomingCall.value.id_llamada)}`;
}

function emitTone() {
    if (!soundEnabled.value || !audioContext || audioContext.state !== 'running') return;
    try {
        const oscillator = audioContext.createOscillator();
        const volume = audioContext.createGain();
        oscillator.frequency.value = 720;
        volume.gain.setValueAtTime(0.035, audioContext.currentTime);
        volume.gain.exponentialRampToValueAtTime(0.001, audioContext.currentTime + 0.24);
        oscillator.connect(volume); volume.connect(audioContext.destination);
        oscillator.start(); oscillator.stop(audioContext.currentTime + 0.25);
    } catch { /* La alerta visual sigue disponible si el navegador bloquea el audio. */ }
}

async function enableSound() {
    try {
        const AudioContextClass = window.AudioContext || window.webkitAudioContext;
        if (!AudioContextClass) throw new Error('Este navegador no admite avisos sonoros.');
        audioContext ??= new AudioContextClass();
        await audioContext.resume();
        soundEnabled.value = audioContext.state === 'running';
        if (incomingCall.value && soundEnabled.value) emitTone();
    } catch (exception) { error.value = exception.message || 'No se pudo activar el sonido.'; }
}

function stopRinging() { window.clearInterval(ringTimer); ringTimer = null; }

watch(incomingCall, (call, previous) => {
    if (!call) { stopRinging(); return; }
    if (Number(call.id_llamada) !== Number(previous?.id_llamada) && soundEnabled.value) {
        stopRinging(); emitTone(); ringTimer = window.setInterval(emitTone, 1800);
    }
});

async function reject() {
    if (!incomingCall.value) return;
    const call = incomingCall.value;
    try {
        const response = await fetch(`/api/llamadas/${call.id_llamada}/rechazar`, {
            method: 'POST', credentials: 'same-origin',
            headers: { Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content ?? '' },
        });
        const result = await response.json();
        if (!response.ok) throw new Error(result.message || 'No se pudo rechazar la llamada.');
        incomingCall.value = null;
        stopRinging();
        error.value = '';
    } catch (exception) { error.value = exception.message || 'No se pudo conectar con el servicio de llamadas.'; }
}

onMounted(() => {
    checkIncoming();
    poller = window.setInterval(checkIncoming, 2500);
    window.addEventListener('focus', checkIncoming);
});
onUnmounted(() => { window.clearInterval(poller); window.removeEventListener('focus', checkIncoming); stopRinging(); audioContext?.close().catch(() => {}); });
</script>

<template>
    <button v-if="!soundEnabled" class="global-call-sound" type="button" @click="enableSound">Activar sonido de llamadas</button>
    <section v-if="incomingCall" class="global-call-backdrop" role="dialog" aria-modal="true" aria-label="Llamada entrante">
        <div class="global-call-card">
            <span class="global-call-icon" aria-hidden="true">☎</span>
            <p class="global-call-eyebrow">Llamada de voz entrante</p>
            <h2>{{ incomingCall.iniciador_nombre }} {{ incomingCall.iniciador_apellido }}</h2>
            <p>{{ incomingCall.id_cita ? `Cita #${incomingCall.id_cita}` : `Solicitud #${incomingCall.id_solicitud}` }}</p>
            <button v-if="!soundEnabled" class="global-call-enable-sound" type="button" @click="enableSound">Activar sonido</button>
            <div class="global-call-actions">
                <button type="button" @click="answer">Contestar</button>
                <button type="button" class="secondary" @click="reject">Rechazar</button>
            </div>
        </div>
    </section>
    <p v-else-if="error" class="global-call-error-banner" role="alert">{{ error }} <button type="button" @click="checkIncoming">Reintentar</button></p>
</template>

<style scoped>
.global-call-backdrop{position:fixed;z-index:10000;inset:0;display:grid;place-items:center;padding:20px;background:#0b1728b8}
.global-call-card{width:min(100%,420px);padding:32px;border-radius:18px;background:#fff;color:#1b2e46;text-align:center;box-shadow:0 24px 80px #07142655;border-top:4px solid #c9a66b}
.global-call-sound{position:fixed;z-index:9000;right:16px;bottom:16px;border:0;border-radius:8px;padding:11px 15px;background:#142640;color:#fff;font-weight:700;box-shadow:0 8px 28px #0b172822;cursor:pointer}
.global-call-icon{display:grid;place-items:center;width:66px;height:66px;margin:0 auto 14px;border-radius:50%;background:#edf1f6;color:#142640;font-size:30px}
.global-call-eyebrow{margin:0;color:#8d6932;font-size:12px;font-weight:800;letter-spacing:1.5px;text-transform:uppercase}
.global-call-card h2{margin:10px 0;color:#142640}.global-call-card p{line-height:1.6}
.global-call-actions{display:flex;justify-content:center;gap:12px;margin-top:22px}.global-call-actions button{border:0;border-radius:8px;padding:12px 18px;background:#142640;color:#fff;font-weight:700;cursor:pointer}
.global-call-actions .secondary{background:#e9eef3;color:#142640}.global-call-error{color:#b91c1c}
.global-call-enable-sound{border:0;border-radius:7px;padding:9px 13px;background:#e9eef3;color:#142640;font-weight:700;cursor:pointer}
.global-call-error-banner{position:fixed;z-index:9999;right:16px;bottom:16px;max-width:min(520px,calc(100% - 32px));margin:0;padding:14px 16px;border:1px solid #fecaca;border-radius:10px;background:#fef2f2;color:#991b1b;box-shadow:0 8px 28px #0b172822}
.global-call-error-banner button{margin-left:10px;border:0;border-radius:6px;padding:7px 11px;background:#142640;color:#fff;font-weight:700;cursor:pointer}
@media(max-width:480px){.global-call-card{padding:25px 19px}.global-call-actions{flex-direction:column}.global-call-actions button{width:100%}}
</style>
