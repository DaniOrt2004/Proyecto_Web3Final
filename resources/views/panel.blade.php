<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="csrf-token" content="{{ csrf_token() }}">
<title>{{ $titulo }} | LegalConecta</title>
@vite(['resources/css/app.css', 'resources/js/app.js'])

<style>
* { box-sizing: border-box; }

body {
    margin: 0;
    font-family: Arial, sans-serif;
    background: #f4f6f9;
    color: #142640;
}

header {
    background: #142640;
    color: white;
    padding: 22px 6%;
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 20px;
    flex-wrap: wrap;
}

.marca {
    font-size: 26px;
    font-weight: bold;
}

.marca span {
    color: #c9a66b;
}

main {
    max-width: 1100px;
    margin: 40px auto;
    padding: 20px;
}

.tarjeta {
    background: white;
    border-radius: 12px;
    padding: 30px;
    border-top: 4px solid #c9a66b;
    box-shadow: 0 8px 30px #14264015;
}

button {
    background: #c9a66b;
    color: #142640;
    border: none;
    padding: 12px 20px;
    border-radius: 6px;
    cursor: pointer;
    font-weight: bold;
}
</style>
</head>

<body><div id="panel-app" data-role="{{ $usuario->rol }}" data-user-id="{{ $usuario->id_usuario }}" data-nombre="{{ $usuario->nombre }} {{ $usuario->apellido }}"></div></body>
</html>
