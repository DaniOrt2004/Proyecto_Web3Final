<?php
// Copiar como config.local.php. No subir config.local.php a GitHub.
return [
    'host' => 'TU_HOST.e.aivencloud.com',
    'port' => 17324,
    'database' => 'legalconecta',
    'username' => 'avnadmin', // Usar una cuenta propia con permisos adecuados; no la de tus compañeras.
    'password' => 'COLOCA_TU_CONTRASENA_AQUI',
    'ssl_ca' => __DIR__ . '/certificados/ca.pem',
];
