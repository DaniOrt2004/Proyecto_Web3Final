<script setup>
import { computed, reactive, ref } from 'vue';

const form = reactive({ nombre: '', apellido: '', correo: '', telefono: '', rol: 'cliente', matricula: '', ciudad: '', contrasena: '', contrasena_confirmation: '' });
const busy = ref(false);
const message = ref('');
const errors = ref({});
const esAbogado = computed(() => form.rol === 'abogado');

async function registrar() {
    busy.value = true; message.value = ''; errors.value = {};
    try {
        const response = await fetch('/registro.php', {
            method: 'POST', credentials: 'same-origin',
            headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content ?? '' },
            body: JSON.stringify(form),
        });
        const data = await response.json();
        if (!response.ok) { errors.value = data.errors ?? {}; message.value = data.message ?? 'Revisa los datos ingresados.'; return; }
        message.value = data.message;
        setTimeout(() => { window.location.href = data.redirect; }, 1100);
    } catch { message.value = 'No se pudo conectar con el servidor. Inténtalo nuevamente.'; }
    finally { busy.value = false; }
}
</script>

<template>
  <main class="register-page"><section class="register-card">
    <a class="brand" href="/">Legal<span>Conecta</span></a>
    <h1>Crear una cuenta</h1><p>Conecta con servicios jurídicos en Bolivia.</p>
    <div v-if="message" class="notice" role="status">{{ message }}</div>
    <form @submit.prevent="registrar" novalidate>
      <label>Tipo de cuenta<select v-model="form.rol"><option value="cliente">Cliente</option><option value="abogado">Abogado</option></select></label>
      <div class="two-col"><label>Nombre<input v-model="form.nombre" maxlength="100" autocomplete="given-name" required><small>{{ errors.nombre?.[0] }}</small></label><label>Apellido<input v-model="form.apellido" maxlength="100" autocomplete="family-name" required><small>{{ errors.apellido?.[0] }}</small></label></div>
      <label>Correo electrónico<input v-model="form.correo" type="email" maxlength="150" autocomplete="email" required><small>{{ errors.correo?.[0] }}</small></label>
      <label>Teléfono <span>(opcional)</span><input v-model="form.telefono" maxlength="20" autocomplete="tel"></label>
      <template v-if="esAbogado"><div class="two-col"><label>Matrícula profesional<input v-model="form.matricula" maxlength="100" required><small>{{ errors.matricula?.[0] }}</small></label><label>Ciudad<input v-model="form.ciudad" maxlength="100" required><small>{{ errors.ciudad?.[0] }}</small></label></div><p class="hint">El perfil profesional requiere aprobación administrativa antes de publicar servicios.</p></template>
      <label>Contraseña<input v-model="form.contrasena" type="password" minlength="8" autocomplete="new-password" required><small>{{ errors.contrasena?.[0] }}</small></label>
      <label>Confirmar contraseña<input v-model="form.contrasena_confirmation" type="password" minlength="8" autocomplete="new-password" required></label>
      <button :disabled="busy">{{ busy ? 'Creando cuenta…' : 'Crear cuenta' }}</button>
    </form>
    <p class="footer-link">¿Ya tienes una cuenta? <a href="/login.php">Iniciar sesión</a></p>
  </section><footer>Proyecto universitario · Los perfiles de demostración son ficticios.</footer></main>
</template>

<style scoped>
.register-page{min-height:100vh;background:#f3f5f8;color:#172b4d;display:flex;flex-direction:column;align-items:center;padding:38px 16px;font-family:Arial,sans-serif}.register-card{width:min(100%,590px);background:white;padding:34px;border-radius:16px;box-shadow:0 8px 32px #172b4d13}.brand{font-size:22px;font-weight:800;color:#172b4d;text-decoration:none}.brand span{color:#b18b4d}.register-card h1{margin:28px 0 5px}.register-card p{color:#657287}.register-card form{display:grid;gap:15px;margin-top:22px}.register-card label{display:grid;gap:7px;font-weight:700;font-size:14px}.register-card label span{font-weight:400;color:#657287}.register-card input,.register-card select{box-sizing:border-box;width:100%;padding:12px;border:1px solid #ccd4df;border-radius:8px;font:inherit}.two-col{display:grid;grid-template-columns:1fr 1fr;gap:14px}.register-card small{color:#a52b2b;font-weight:400}.hint{padding:10px 12px;background:#f7f4ee;border-radius:8px;font-size:13px}.notice{padding:12px;background:#edf6ef;color:#275b34;border-radius:8px}.register-card button{border:0;border-radius:8px;padding:14px;background:#172b4d;color:#fff;font-weight:700;cursor:pointer}.register-card button:disabled{opacity:.6}.footer-link{text-align:center;margin-top:22px!important}.footer-link a{color:#172b4d;font-weight:700}.register-page footer{color:#657287;font-size:12px;margin-top:20px}@media(max-width:520px){.register-card{padding:24px}.two-col{grid-template-columns:1fr}}
</style>
