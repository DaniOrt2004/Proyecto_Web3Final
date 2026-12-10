<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\AutenticacionController;
use App\Http\Controllers\RegistroController;
use App\Http\Controllers\ServiciosController;
use App\Http\Controllers\SolicitudesController;
use App\Http\Controllers\ResenasController;
use App\Http\Controllers\AdministracionController;
use App\Http\Controllers\ChatController;
use App\Http\Controllers\PagosController;
use App\Http\Controllers\NotificacionesController;
use App\Http\Controllers\ProfesionalesController;

Route::view('/', 'inicio')->name('inicio');
Route::view('/registro.php', 'registro')->name('registro.formulario');
Route::view('/perfil-abogado.php', 'perfil-abogado')->name('abogado.perfil');
Route::get('/api-abogados.php/{id}', [ProfesionalesController::class, 'publico'])->whereNumber('id');
Route::post('/registro.php', [RegistroController::class, 'crear'])->middleware('throttle:5,1')->name('registro.crear');

Route::view('/prueba-vue', 'welcome')->name('prueba.vue');

Route::get('/login.php', [
    AutenticacionController::class,
    'formulario'
])->name('login');

Route::post('/login.php', [
    AutenticacionController::class,
    'ingresar'
])->middleware('throttle:5,1');

Route::get('/api-sesion.php', [
    AutenticacionController::class,
    'sesion'
]);

Route::post('/logout.php', [
    AutenticacionController::class,
    'salir'
])->middleware('auth');


Route::get('/panel-cliente.php', function () {
    $usuario = auth()->user();

    abort_unless(
        $usuario->rol === 'cliente' &&
        $usuario->estado === 'activo', 403
    );

    return view('panel', [
        'usuario' => $usuario,
        'titulo' => 'Panel del cliente'
    ]);
})->middleware('auth');

Route::get('/panel-abogado.php', function () {
    $usuario = auth()->user();

    abort_unless(
        $usuario->rol === 'abogado' &&
        $usuario->estado === 'activo', 403
    );

    return view('panel', [
        'usuario' => $usuario,
        'titulo' => 'Panel del abogado'
    ]);
})->middleware('auth');

Route::get('/admin/dashboard.php', function () {
    $usuario = auth()->user();

    abort_unless(
        $usuario->rol === 'administrador' &&
        $usuario->estado === 'activo', 403
    );

    return view('panel', [
        'usuario' => $usuario,
        'titulo' => 'Panel administrativo'
    ]);
})->middleware('auth');


Route::get('/api-abogados.php', [
    \App\Http\Controllers\AbogadosController::class,
    'listar'
])->name('abogados.listar');

Route::middleware(['auth', 'active.account', 'throttle:60,1'])->group(function () {
    Route::get('/api-servicios.php', [ServiciosController::class, 'index']);
    Route::post('/api-servicios.php', [ServiciosController::class, 'guardar']);
    Route::put('/api-servicios.php/{id}', [ServiciosController::class, 'guardar']);
    Route::get('/api-solicitudes.php', [SolicitudesController::class, 'index']);
    Route::post('/api-solicitudes.php', [SolicitudesController::class, 'crear']);
    Route::patch('/api-solicitudes.php/{id}', [SolicitudesController::class, 'estado']);
    Route::post('/api-resenas.php', [ResenasController::class, 'crear']);
    Route::get('/admin/api/dashboard', [AdministracionController::class, 'dashboard']);
    Route::get('/admin/api/abogados', [AdministracionController::class, 'abogados']);
    Route::get('/admin/api/usuarios', [AdministracionController::class, 'usuarios']);
    Route::get('/admin/api/servicios', [AdministracionController::class, 'servicios']);
    Route::patch('/admin/api/servicios/{id}', [AdministracionController::class, 'cambiarServicio']);
    Route::get('/admin/api/solicitudes', [AdministracionController::class, 'solicitudes']);
    Route::get('/admin/api/resenas', [AdministracionController::class, 'resenas']);
    Route::patch('/admin/api/resenas/{id}', [AdministracionController::class, 'moderarResena']);
    Route::get('/admin/api/abogados/{id}/documentos', [AdministracionController::class, 'documentos']);
    Route::patch('/admin/api/documentos/{id}', [AdministracionController::class, 'revisarDocumento']);
    Route::patch('/admin/api/abogados/{id}', [AdministracionController::class, 'decision']);
    Route::patch('/admin/api/usuarios/{id}', [AdministracionController::class, 'estadoUsuario']);
    Route::get('/api-abogado/perfil', [ProfesionalesController::class, 'propio']);
    Route::put('/api-abogado/perfil', [ProfesionalesController::class, 'actualizar']);
    Route::post('/api-abogado/documentos', [ProfesionalesController::class, 'subirDocumento']);
    Route::get('/api-abogado/documentos/{id}', [ProfesionalesController::class, 'documento']);
    Route::get('/api-casos/{id}/mensajes', [ChatController::class, 'index']);
    Route::post('/api-casos/{id}/mensajes', [ChatController::class, 'enviar']);
    Route::post('/api-casos/{id}/mensajes/leidos', [ChatController::class, 'leidos']);
    Route::get('/api-casos/{id}/mensajes/{mensaje}/archivo', [ChatController::class, 'archivo']);
    Route::put('/api-casos/{id}/monto', [PagosController::class, 'acuerdo']);
    Route::post('/api-abogado/qr', [PagosController::class, 'qr']);
    Route::get('/api-casos/{id}/qr', [PagosController::class, 'verQr']);
    Route::get('/api-casos/{id}/pagos', [PagosController::class, 'index']);
    Route::post('/api-casos/{id}/pagos', [PagosController::class, 'registrar']);
    Route::patch('/api-casos/{id}/pagos/{pago}', [PagosController::class, 'revisar']);
    Route::get('/api-casos/{id}/pagos/{pago}/comprobante', [PagosController::class, 'comprobante']);
    Route::get('/api-notificaciones.php', [NotificacionesController::class, 'index']);
    Route::post('/api-notificaciones.php/{id}/leer', [NotificacionesController::class, 'leer']);
    Route::post('/api-notificaciones.php/leer-todas', [NotificacionesController::class, 'leerTodas']);
});

