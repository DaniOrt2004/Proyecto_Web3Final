<script setup>
import { ref } from 'vue';

const correo = ref('');
const contrasena = ref('');
const error = ref('');
const cargando = ref(false);
const sessionExpired = ref(false);
function recargarAcceso() { window.location.reload(); }

async function ingresar() {
    error.value = '';
    cargando.value = true;

    try {
        const respuesta = await fetch('/acceso', {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': document.querySelector(
                    'meta[name="csrf-token"]'
                ).content
            },
            body: JSON.stringify({
                correo: correo.value,
                contrasena: contrasena.value
            })
        });

        const datos = await respuesta.json();

        if (!respuesta.ok) {
            sessionExpired.value = respuesta.status === 419;
            error.value = sessionExpired.value
                ? 'La sesión de acceso venció. Recarga la página para obtener una sesión nueva e inténtalo otra vez.'
                : respuesta.status === 429
                    ? 'Se alcanzó el límite temporal de solicitudes. Espera un momento e inténtalo nuevamente.'
                    : datos.message || 'No se pudo iniciar sesión.';
            return;
        }

        window.location.href = datos.redirect;

    } catch (e) {
        error.value = 'No se pudo conectar con el servidor.';
    } finally {
        cargando.value = false;
    }
}
</script>

<template>
    <header class="cabecera">
        <a href="/" class="marca">
            Legal<span>Conecta</span>
        </a>
        <a href="/">Volver al inicio</a>
    </header>

    <main class="contenedor">
        <section class="tarjeta">
            <h1>Iniciar sesión</h1>
            <p class="subtitulo">
                Bienvenido a LegalConecta
            </p>

            <form @submit.prevent="ingresar">

                <label for="correo">
                    Correo electrónico
                </label>

                <input
                    id="correo"
                    v-model="correo"
                    type="email"
                    autocomplete="email"
                    required
                >

                <label for="contrasena">
                    Contraseña
                </label>

                <input
                    id="contrasena"
                    v-model="contrasena"
                    type="password"
                    autocomplete="current-password"
                    required
                >

                <p v-if="error" class="error" role="alert">
                    {{ error }}
                </p>
                <button v-if="sessionExpired" type="button" class="secondary" @click="recargarAcceso">
                    Recargar acceso
                </button>

                <button type="submit" :disabled="cargando">
                    {{ cargando ? 'Ingresando...' : 'Ingresar' }}
                </button>

            </form>

            <p class="registro">
                ¿No tienes una cuenta?
                <a href="/registro">Regístrate aquí</a>
            </p>
        </section>
    </main>

    <footer>
        LegalConecta · Plataforma de servicios jurídicos
    </footer>
</template>

<style scoped>
.cabecera {
    background: #142640;
    color: white;
    padding: 22px 6%;
    display: flex;
    justify-content: space-between;
    align-items: center;
}

.cabecera a {
    color: white;
    text-decoration: none;
}

.marca {
    font-size: 26px;
    font-weight: bold;
}

.marca span {
    color: #c9a66b;
}

.contenedor {
    min-height: 75vh;
    display: flex;
    justify-content: center;
    align-items: center;
    padding: 30px 16px;
    background: #f4f6f9;
}

.tarjeta {
    background: white;
    width: 100%;
    max-width: 440px;
    padding: 36px;
    border-radius: 12px;
    box-shadow: 0 8px 30px #14264015;
    border-top: 4px solid #c9a66b;
}

h1 {
    color: #142640;
    margin-bottom: 10px;
}

.subtitulo {
    color: #64748b;
    margin-bottom: 28px;
}

label {
    display: block;
    color: #142640;
    font-weight: 600;
    margin: 16px 0 8px;
}

input {
    width: 100%;
    padding: 13px;
    border: 1px solid #cbd5e1;
    border-radius: 6px;
    box-sizing: border-box;
}

button {
    width: 100%;
    padding: 14px;
    background: #142640;
    color: white;
    border: none;
    border-radius: 6px;
    margin-top: 24px;
    font-weight: bold;
    cursor: pointer;
}

button:disabled {
    opacity: .6;
    cursor: wait;
}

.error {
    color: #b91c1c;
    background: #fef2f2;
    padding: 12px;
    border-radius: 6px;
}

.registro {
    text-align: center;
    margin-top: 24px;
}

.registro a {
    color: #142640;
    font-weight: bold;
}

footer {
    background: #142640;
    color: white;
    padding: 22px;
    text-align: center;
}
</style>
