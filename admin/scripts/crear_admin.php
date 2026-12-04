<?php
// Solo se ejecuta desde la terminal, no desde el navegador.
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit('Solo terminal.'); }
require dirname(__DIR__) . '/app/bootstrap.php';
echo "CREAR ADMINISTRADOR DE LEGALCONECTA\n";
function ask(string $label): string { echo $label; return trim((string)fgets(STDIN)); }
$nombre = ask('Nombre: ');
$apellido = ask('Apellido: ');
$correo = ask('Correo: ');
$pass = ask('Contraseña (se verá al escribir): ');
if (!$nombre || !$apellido || !filter_var($correo,FILTER_VALIDATE_EMAIL) || strlen($pass)<12) {
    exit("Datos inválidos. Usa correo válido y contraseña de al menos 12 caracteres.\n");
}
try {
    $sql = 'INSERT INTO usuarios (nombre, apellido, correo, contrasena, rol, estado) VALUES (?, ?, ?, ?, ?, ?)';
    $s = db()->prepare($sql);
    $s->execute([$nombre,$apellido,$correo,password_hash($pass,PASSWORD_DEFAULT),'administrador','activo']);
    echo "Administrador registrado. No compartas esta contraseña.\n";
} catch(Throwable $e) { error_log($e->getMessage()); echo "No se pudo crear el administrador: comprueba la conexión o si el correo ya existe.\n"; exit(1); }
