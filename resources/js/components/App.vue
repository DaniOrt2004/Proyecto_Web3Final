<script setup>
import { ref } from 'vue';

const mensaje = ref('Laravel y Vue.js conectados correctamente');
</script>

<template>
    <main style="padding:40px;font-family:Arial">
        <h1>LegalConecta</h1>
        <p>{{ mensaje }}</p>
        <p>Plataforma de servicios juridicos</p>
    </main>
</template>
