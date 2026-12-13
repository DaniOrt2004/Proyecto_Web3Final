<script setup>
import { computed, onMounted, onUnmounted, ref } from 'vue';

const abogados = ref([]);
const cargando = ref(true);
const error = ref('');
const resultados = ref([]);
const contador = document.getElementById('contadorResultados');

function normalizar(value) {
    return String(value ?? '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLocaleLowerCase('es').trim();
}

function filtrar() {
    const nombre = normalizar(document.getElementById('buscarNombre')?.value);
    const especialidad = normalizar(document.getElementById('buscarEspecialidad')?.value);
    const ciudad = normalizar(document.getElementById('buscarCiudad')?.value);
    const experiencia = Number(document.getElementById('buscarExperiencia')?.value || 0);
    const calificacion = Number(document.getElementById('buscarCalificacion')?.value || 0);
    const orden = document.getElementById('ordenAbogados')?.value;

    const encontrados = abogados.value.filter(a => normalizar(a.nombre).includes(nombre)
        && (!especialidad || normalizar(a.especialidades).split(',').some(item => item.trim() === especialidad))
        && normalizar(a.ciudad).includes(ciudad)
        && Number(a.experiencia || 0) >= experiencia
        && (!calificacion || (a.calificacion !== null && Number(a.calificacion) >= calificacion)));

    encontrados.sort((a, b) => {
        if (orden === 'calificacion') return (Number(b.calificacion ?? -1) - Number(a.calificacion ?? -1)) || (b.total_resenas - a.total_resenas);
        if (orden === 'experiencia') return b.experiencia - a.experiencia;
        if (orden === 'resenas') return b.total_resenas - a.total_resenas;
        return a.nombre.localeCompare(b.nombre, 'es');
    });
    resultados.value = encontrados;
    if (contador) contador.textContent = `${encontrados.length} ${encontrados.length === 1 ? 'abogado encontrado' : 'abogados encontrados'}`;
}

function enviar(event) {
    event.preventDefault();
    filtrar();
    document.getElementById('abogados')?.scrollIntoView({ behavior: 'smooth', block: 'start' });
}

function limpiar() {
    document.getElementById('formBusqueda')?.reset();
    filtrar();
}

onMounted(async () => {
    const form = document.getElementById('formBusqueda');
    const botonLimpiar = document.getElementById('limpiarFiltros');
    form?.addEventListener('submit', enviar);
    botonLimpiar?.addEventListener('click', limpiar);
    try {
        const response = await fetch('/api/abogados', { headers: { Accept: 'application/json' } });
        if (!response.ok) throw new Error();
        const data = await response.json();
        if (!Array.isArray(data.abogados)) throw new Error();
        abogados.value = data.abogados;
        const especialidad = document.getElementById('buscarEspecialidad');
        if (especialidad && Array.isArray(data.filtros?.especialidades)) {
            especialidad.replaceChildren(new Option('Todas las especialidades', ''));
            data.filtros.especialidades.forEach(item => especialidad.add(new Option(item.nombre, item.nombre)));
        }
        const ciudades = document.getElementById('ciudadesDisponibles');
        if (ciudades && Array.isArray(data.filtros?.ciudades)) {
            ciudades.replaceChildren(...data.filtros.ciudades.map(ciudad => {
                const option = document.createElement('option'); option.value = ciudad; return option;
            }));
        }
        filtrar();
    } catch {
        error.value = 'No fue posible cargar los abogados. Actualiza la página e inténtalo nuevamente.';
        if (contador) contador.textContent = 'No disponible';
    } finally { cargando.value = false; }
    onUnmounted(() => { form?.removeEventListener('submit', enviar); botonLimpiar?.removeEventListener('click', limpiar); });
});
</script>

<template>
  <div class="lista-abogados">
    <div v-if="cargando" class="empty-state">Consultando abogados disponibles…</div>
    <div v-else-if="error" class="empty-state">{{ error }}</div>
    <div v-else-if="resultados.length === 0" class="empty-state">No se encontraron abogados con esos filtros. Prueba otra búsqueda.</div>
    <article v-for="abogado in resultados" :key="abogado.id_abogado" class="tarjeta">
      <div class="lawyer-head"><div class="avatar" aria-hidden="true">{{ abogado.nombre?.split(' ').map(p => p[0]).slice(0, 2).join('') }}</div>
        <div><h3>{{ abogado.nombre || 'Profesional' }}</h3><p class="lawyer-role">Perfil profesional</p><span v-if="abogado.es_demo" class="lc-demo-tag">Datos ficticios</span></div>
      </div>
      <div class="specialty-line">{{ abogado.especialidades || 'Especialidades aún no registradas' }}</div>
      <p v-if="abogado.descripcion" class="lawyer-description">{{ abogado.descripcion }}</p>
      <div class="lawyer-meta">Ubicación: {{ abogado.ciudad || 'No indicada' }}</div>
      <div class="lawyer-meta">Experiencia: {{ Number(abogado.experiencia || 0) }} años</div>
      <div class="rating">{{ abogado.calificacion !== null ? `★ ${abogado.calificacion} / 5 · ${abogado.total_resenas} reseña(s)` : 'Sin calificaciones todavía' }}</div>
      <a class="profile-btn" :href="`/abogados/${encodeURIComponent(abogado.id_abogado)}`">Ver perfil profesional →</a>
    </article>
  </div>
</template>

<style scoped>
.lawyer-description{color:#536a80;font-size:14px;line-height:1.55;margin:9px 0;display:-webkit-box;-webkit-line-clamp:3;-webkit-box-orient:vertical;overflow:hidden}
</style>
