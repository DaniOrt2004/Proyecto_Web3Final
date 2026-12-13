<script setup>
import { onMounted, ref } from 'vue';
const id = new URLSearchParams(location.search).get('id') ?? location.pathname.match(/^\/abogados\/(\d+)\/?$/)?.[1];
const lawyer = ref(null), error = ref(''), notice = ref(''), busy = ref(false), user = ref(null);
async function cargar() {
    try {
        const [profile, session] = await Promise.all([
            fetch(`/api/abogados/${encodeURIComponent(id)}`, { headers: { Accept: 'application/json' } }).then(r => { if (!r.ok) throw new Error('Perfil no disponible.'); return r.json(); }),
            fetch('/api/sesion', { headers: { Accept: 'application/json' } }).then(r => r.ok ? r.json() : null),
        ]);
        lawyer.value = profile.abogado; user.value = session?.usuario ?? null;
    } catch (e) { error.value = e.message; }
}
async function solicitar(service) {
    if (!user.value) { location.href = '/acceso'; return; }
    if (user.value.rol !== 'cliente') { error.value = 'Solo las cuentas de cliente pueden solicitar servicios.'; return; }
    const mensaje = window.prompt(`Describe tu consulta sobre “${service.titulo}”:`);
    if (mensaje === null) return;
    busy.value = true; error.value = '';
    try {
        const response = await fetch('/api/solicitudes', { method: 'POST', credentials: 'same-origin', headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content ?? '' }, body: JSON.stringify({ id_servicio: service.id_servicio, mensaje }) });
        const data = await response.json(); if (!response.ok) throw new Error(data.message ?? 'No se pudo enviar la solicitud.'); notice.value = data.message;
    } catch (e) { error.value = e.message; } finally { busy.value = false; }
}
onMounted(cargar);
</script>

<template><main class="profile"><header><a href="/">Legal<span>Conecta</span></a><nav><a href="/">Inicio</a><a v-if="user" :href="user.rol === 'administrador' ? '/administracion' : (user.rol === 'abogado' ? '/panel/abogado' : '/panel/cliente')">Mi panel</a><a v-else href="/acceso">Iniciar sesión</a></nav></header><p v-if="error" class="alert">{{ error }}</p><p v-if="notice" class="success">{{ notice }}</p><p v-if="busy">Enviando solicitud…</p><template v-if="lawyer"><section class="hero"><span>Perfil profesional aprobado</span><h1>{{ lawyer.nombre }} {{ lawyer.apellido }}</h1><p>{{ lawyer.ciudad || 'Bolivia' }} · {{ lawyer.experiencia || 0 }} años de experiencia</p><p v-if="lawyer.es_demo" class="demo">Perfil de datos ficticios</p><div class="rating">{{ lawyer.calificacion !== null ? `★ ${lawyer.calificacion} / 5 · ${lawyer.total_resenas} reseñas` : 'Sin calificaciones registradas' }}</div></section><section><h2>Presentación</h2><p>{{ lawyer.descripcion || 'Este profesional aún no agregó una descripción.' }}</p><h2>Especialidades</h2><div class="pills"><span v-for="e in lawyer.especialidades" :key="e">{{ e }}</span><span v-if="!lawyer.especialidades.length">Aún no registradas</span></div></section><section><h2>Disponibilidad semanal</h2><p class="availability-note">Horarios en hora de Bolivia (UTC−4).</p><ul class="availability-list"><li v-for="(slot,index) in lawyer.disponibilidad" :key="`${slot.dia}-${slot.hora_inicio}-${index}`"><b>{{ slot.dia }}</b><span>{{ slot.hora_inicio }}–{{ slot.hora_fin }}</span></li></ul><p v-if="!lawyer.disponibilidad?.length">Este profesional todavía no publicó horarios. Puedes consultar su disponibilidad al solicitar una cita.</p><a v-if="user?.rol === 'cliente'" class="appointment-link" :href="`/panel/cliente?tab=citas&abogado=${lawyer.id_abogado}`">Solicitar una cita</a><a v-else-if="!user" class="appointment-link" href="/acceso">Inicia sesión para solicitar una cita</a></section><section><h2>Servicios</h2><div class="cards"><article v-for="s in lawyer.servicios" :key="s.id_servicio" class="card"><h3>{{ s.titulo }}</h3><p>{{ s.descripcion }}</p><b>{{ s.precio_referencial ? `Precio referencial: Bs ${s.precio_referencial}` : 'Precio a convenir' }}</b><button @click="solicitar(s)">Solicitar este servicio</button></article><p v-if="!lawyer.servicios.length">No hay servicios activos disponibles.</p></div></section><section><h2>Reseñas de clientes</h2><article v-for="r in lawyer.resenas" :key="r.fecha_resena + r.cliente_nombre" class="review"><b>{{ r.cliente_nombre }} · {{ r.calificacion }}/5</b><small>{{ r.fecha_resena }}</small><p>{{ r.comentario || 'Sin comentario.' }}</p></article><p v-if="!lawyer.resenas.length">Todavía no hay reseñas.</p></section></template></main></template>

<style scoped>
.profile{max-width:1000px;margin:auto;padding:0 20px 50px;color:#172b4d;font-family:Arial,sans-serif}.profile header{display:flex;justify-content:space-between;align-items:center;padding:20px 0;border-bottom:1px solid #e2e8ef}.profile header>a{font-size:23px;font-weight:800;color:#172b4d;text-decoration:none}.profile header span{color:#b18b4d}.profile nav{display:flex;gap:18px}.profile nav a{color:#435b70}.hero{background:#172b4d;color:#fff;margin:28px 0;padding:34px;border-radius:16px}.hero span{color:#dfc58f;text-transform:uppercase;font-size:12px;font-weight:bold;letter-spacing:1px}.hero h1{font:normal 38px Georgia,serif;margin:13px 0}.hero p{color:#d6e0ec}.hero .demo{display:inline-block;background:#ffffff18;padding:8px;border-radius:6px}.rating{color:#efd49d;margin-top:18px}section{margin:30px 0}section h2{font:normal 25px Georgia,serif;margin:22px 0 12px}.pills,.cards{display:flex;gap:12px;flex-wrap:wrap}.pills span{background:#edf1f5;padding:9px 13px;border-radius:18px}.card,.review{background:#fff;border:1px solid #e3e8ee;border-radius:12px;padding:18px;flex:1 1 260px}.card h3{margin-top:0}.card p,.review p{color:#536a80;line-height:1.6}.card button{display:block;margin-top:15px;width:100%;border:0;border-radius:7px;padding:12px;background:#172b4d;color:#fff;font-weight:700;cursor:pointer}.review{margin:10px 0}.review small{display:block;color:#687b8e;margin-top:6px}.alert,.success{padding:12px;border-radius:8px;background:#fff0ee;color:#97372d}.success{background:#edf7ee;color:#275b34}.profile footer{margin-top:45px;border-top:1px solid #e2e8ef;padding-top:20px;color:#687b8e;font-size:13px}
</style>

<style scoped>
.availability-note{margin:0 0 10px;color:#687b8e;font-size:13px}.availability-list{list-style:none;padding:0;margin:0 0 16px;display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,220px),1fr));gap:8px}.availability-list li{display:flex;justify-content:space-between;gap:8px;background:#f6f8fa;border:1px solid #e3e8ee;border-radius:8px;padding:11px}.appointment-link{display:inline-flex;align-items:center;justify-content:center;min-height:42px;padding:10px 15px;border-radius:7px;background:#172b4d;color:white;font-weight:700;text-decoration:none}@media(max-width:540px){.profile{padding:0 14px 34px}.profile header{align-items:flex-start;gap:12px;flex-wrap:wrap}.profile nav{gap:12px}.hero{padding:24px 18px}.hero h1{font-size:30px}}
</style>
