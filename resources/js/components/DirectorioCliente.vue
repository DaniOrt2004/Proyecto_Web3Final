<script setup>
import { computed, onMounted, ref } from 'vue';

const emit = defineEmits(['agendar']);
const lawyers = ref([]), filters = ref({ nombre: '', especialidad: '', ciudad: '' });
const specialties = ref([]), cities = ref([]), loading = ref(true), error = ref('');

const normalize = value => String(value ?? '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLocaleLowerCase('es').trim();
function clearFilters() { filters.value = { nombre: '', especialidad: '', ciudad: '' }; }
const results = computed(() => lawyers.value.filter(lawyer => normalize(lawyer.nombre).includes(normalize(filters.value.nombre))
    && (!filters.value.especialidad || normalize(lawyer.especialidades).split(',').some(item => normalize(item) === normalize(filters.value.especialidad)))
    && (!filters.value.ciudad || normalize(lawyer.ciudad) === normalize(filters.value.ciudad))));

async function load() {
    loading.value = true; error.value = '';
    try {
        const response = await fetch('/api/abogados', { headers: { Accept: 'application/json' }, cache: 'no-store' });
        const data = await response.json();
        if (!response.ok) throw new Error(data.error || 'No se pudo cargar el directorio.');
        lawyers.value = Array.isArray(data.abogados) ? data.abogados : [];
        specialties.value = data.filtros?.especialidades ?? [];
        cities.value = data.filtros?.ciudades ?? [];
    } catch (e) { error.value = e.message; }
    finally { loading.value = false; }
}

onMounted(load);
</script>

<template>
  <section class="directory-client">
    <header class="directory-heading"><div><p class="eyebrow">Profesionales verificados</p><h2>Directorio de abogados</h2><p class="muted">Consulta perfiles aprobados, experiencia, servicios, precios y reseñas.</p></div><span class="status">{{ results.length }} resultados</span></header>
    <form class="directory-filters" @submit.prevent>
      <label>Buscar por nombre<input v-model="filters.nombre" type="search" placeholder="Nombre del abogado"></label>
      <label>Especialidad<select v-model="filters.especialidad"><option value="">Todas</option><option v-for="item in specialties" :key="item.id_especialidad" :value="item.nombre">{{ item.nombre }}</option></select></label>
      <label>Ciudad<select v-model="filters.ciudad"><option value="">Todas</option><option v-for="city in cities" :key="city" :value="city">{{ city }}</option></select></label>
      <button type="button" class="secondary" @click="clearFilters">Limpiar filtros</button>
    </form>
    <div v-if="error" class="alert error">{{ error }} <button class="secondary" @click="load">Reintentar</button></div>
    <p v-else-if="loading" class="muted">Cargando abogados…</p>
    <p v-else-if="!results.length" class="muted">No encontramos abogados con esos filtros.</p>
    <div v-else class="directory-cards">
      <article v-for="lawyer in results" :key="lawyer.id_abogado" class="lawyer-card">
        <div class="lawyer-card-heading"><div class="lawyer-avatar" aria-hidden="true">{{ lawyer.nombre?.split(' ').map(part => part[0]).slice(0,2).join('') }}</div><div><h3>{{ lawyer.nombre }}</h3><p>{{ lawyer.ciudad || 'Ubicación no indicada' }}</p><span v-if="lawyer.es_demo" class="status fictitious">Perfil de datos ficticios</span></div></div>
        <p class="lawyer-specialties">{{ lawyer.especialidades || 'Especialidades no registradas' }}</p>
        <p class="muted">{{ Number(lawyer.experiencia || 0) }} años de experiencia · {{ lawyer.calificacion !== null ? `★ ${lawyer.calificacion} (${lawyer.total_resenas} reseñas)` : 'Sin reseñas registradas' }}</p>
        <div class="lawyer-card-actions"><a class="button-link" :href="`/abogados/${encodeURIComponent(lawyer.id_abogado)}`">Ver perfil y servicios</a><button @click="emit('agendar', lawyer)">Agendar cita</button></div>
      </article>
    </div>
  </section>
</template>

<style scoped>
.directory-client{display:grid;gap:18px}.directory-heading{display:flex;justify-content:space-between;align-items:flex-start;gap:14px;flex-wrap:wrap}.directory-heading h2{margin:4px 0}.directory-filters{display:grid;grid-template-columns:repeat(3,minmax(0,1fr)) auto;align-items:end;gap:10px;padding:16px;background:#fff;border:1px solid #e2e8ef;border-radius:12px}.directory-filters label{display:grid;gap:6px;font-size:13px;font-weight:700}.directory-filters input,.directory-filters select{width:100%;min-width:0;padding:10px;border:1px solid #d8e0e8;border-radius:7px;font:inherit}.directory-cards{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,290px),1fr));gap:14px}.lawyer-card{display:grid;gap:12px;align-content:start;background:white;border:1px solid #e2e8ef;border-top:3px solid #d5b77b;border-radius:12px;padding:17px;min-width:0}.lawyer-card-heading{display:flex;gap:12px;align-items:center}.lawyer-card h3{margin:0;overflow-wrap:anywhere}.lawyer-card-heading p{margin:4px 0;color:#687b8e;font-size:13px}.lawyer-avatar{display:grid;place-items:center;flex:0 0 46px;height:46px;border-radius:50%;background:#172b4d;color:#d5b77b;font-weight:700}.fictitious{font-size:10px}.lawyer-specialties{margin:0;color:#536a80;line-height:1.45}.lawyer-card-actions{display:flex;flex-wrap:wrap;gap:8px;align-items:center}.button-link{display:inline-flex;align-items:center;min-height:40px;padding:9px 12px;border-radius:7px;background:#edf1f5;color:#172b4d;text-decoration:none;font-size:13px;font-weight:700}.lawyer-card-actions button{min-height:40px}@media(max-width:720px){.directory-filters{grid-template-columns:1fr 1fr}.directory-filters button{grid-column:1/-1}.lawyer-card-actions>*{flex:1;justify-content:center}}@media(max-width:390px){.directory-filters{grid-template-columns:1fr}}
</style>
