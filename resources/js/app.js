import './bootstrap';
import { createApp } from 'vue';
import App from './components/App.vue';
import Login from './components/Login.vue';
import Registro from './components/Registro.vue';
import Directorio from './components/Directorio.vue';
import Panel from './components/Panel.vue';
import PerfilPublico from './components/PerfilPublico.vue';
import GlobalIncomingCalls from './components/GlobalIncomingCalls.vue';

const login = document.getElementById('login-app');
const app = document.getElementById('app');
const registro = document.getElementById('registro-app');
const directorio = document.getElementById('directorio-vue');
const panel = document.getElementById('panel-app');
const perfil = document.getElementById('perfil-app');
const globalCalls = document.getElementById('llamada-global-app');

if (globalCalls) createApp(GlobalIncomingCalls).mount(globalCalls);

if (perfil) {
    createApp(PerfilPublico).mount(perfil);
} else if (panel) {
    createApp(Panel).mount(panel);
} else if (directorio) {
    createApp(Directorio).mount(directorio);
} else if (registro) {
    createApp(Registro).mount(registro);
} else if (login) {
    createApp(Login).mount(login);
} else if (app) {
    createApp(App).mount(app);
}
