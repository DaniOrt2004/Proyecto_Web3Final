<?php

use App\Http\Controllers\AdministracionController;
use App\Http\Controllers\AutenticacionController;
use App\Http\Controllers\AbogadosController;
use App\Http\Controllers\CitasController;
use App\Http\Controllers\ChatController;
use App\Http\Controllers\ClientesController;
use App\Http\Controllers\LlamadasController;
use App\Http\Controllers\NotificacionesController;
use App\Http\Controllers\PagosController;
use App\Http\Controllers\ProfesionalesController;
use App\Http\Controllers\RegistroController;
use App\Http\Controllers\ResenasController;
use App\Http\Controllers\ServiciosController;
use App\Http\Controllers\SolicitudesController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::view('/', 'inicio')->name('inicio');
Route::view('/registro', 'registro')->name('registro.formulario');
Route::post('/registro', [RegistroController::class, 'crear'])->middleware('throttle:5,1')->name('registro.crear');
Route::view('/acceso', 'login')->name('login');
Route::post('/acceso', [AutenticacionController::class, 'ingresar'])->middleware('throttle:60,1')->name('login.crear');
Route::post('/salir', [AutenticacionController::class, 'salir'])->middleware('auth')->name('logout');
Route::get('/api/sesion', [AutenticacionController::class, 'sesion'])->name('api.sesion');
Route::get('/api/abogados', [AbogadosController::class, 'listar'])->name('api.abogados.index');
Route::get('/api/abogados/{id}', [ProfesionalesController::class, 'publico'])->whereNumber('id')->name('api.abogados.show');
Route::get('/abogados/{id}', fn (int $id) => view('perfil-abogado', ['id' => $id]))->whereNumber('id')->name('abogados.show');

$panelForRole = static fn (string $role) => match ($role) {
    'administrador' => route('panel.administracion'),
    'abogado' => route('panel.abogado'),
    default => route('panel.cliente'),
};

Route::middleware('auth')->group(function () use ($panelForRole) {
    Route::get('/panel/cliente', function () use ($panelForRole) {
        $usuario = auth()->user();
        abort_unless($usuario->estado === 'activo', 403);
        if ($usuario->rol !== 'cliente') return redirect()->to($panelForRole($usuario->rol));
        return view('panel', ['usuario' => $usuario, 'titulo' => 'Panel del cliente']);
    })->name('panel.cliente');

    Route::get('/panel/abogado', function () use ($panelForRole) {
        $usuario = auth()->user();
        abort_unless($usuario->estado === 'activo', 403);
        if ($usuario->rol !== 'abogado') return redirect()->to($panelForRole($usuario->rol));
        return view('panel', ['usuario' => $usuario, 'titulo' => 'Panel del abogado']);
    })->name('panel.abogado');

    Route::get('/administracion', function () use ($panelForRole) {
        $usuario = auth()->user();
        abort_unless($usuario->estado === 'activo', 403);
        if ($usuario->rol !== 'administrador') return redirect()->to($panelForRole($usuario->rol));
        return view('panel', ['usuario' => $usuario, 'titulo' => 'Panel administrativo']);
    })->name('panel.administracion');
});

Route::prefix('api')->name('api.')->middleware(['auth', 'active.account', 'throttle:api'])->group(function () {
    Route::get('/servicios', [ServiciosController::class, 'index'])->name('servicios.index');
    Route::post('/servicios', [ServiciosController::class, 'guardar'])->name('servicios.store');
    Route::put('/servicios/{id}', [ServiciosController::class, 'guardar'])->name('servicios.update');
    Route::get('/solicitudes', [SolicitudesController::class, 'index'])->name('solicitudes.index');
    Route::post('/solicitudes', [SolicitudesController::class, 'crear'])->name('solicitudes.store');
    Route::patch('/solicitudes/{id}', [SolicitudesController::class, 'estado'])->name('solicitudes.estado');
    Route::post('/resenas', [ResenasController::class, 'crear'])->name('resenas.store');
    Route::get('/notificaciones', [NotificacionesController::class, 'index'])->name('notificaciones.index');
    Route::post('/notificaciones/{id}/leer', [NotificacionesController::class, 'leer'])->name('notificaciones.leer');
    Route::post('/notificaciones/leer-todas', [NotificacionesController::class, 'leerTodas'])->name('notificaciones.leer-todas');

    Route::prefix('abogado')->name('abogado.')->group(function () {
        Route::get('/perfil', [ProfesionalesController::class, 'propio'])->name('perfil');
        Route::put('/perfil', [ProfesionalesController::class, 'actualizar'])->name('perfil.actualizar');
        Route::post('/documentos', [ProfesionalesController::class, 'subirDocumento'])->name('documentos.store');
        Route::get('/documentos/{id}', [ProfesionalesController::class, 'documento'])->name('documentos.show');
        Route::get('/disponibilidad', [CitasController::class, 'disponibilidadPropia'])->name('disponibilidad');
        Route::put('/disponibilidad', [CitasController::class, 'guardarDisponibilidad'])->name('disponibilidad.actualizar');
        Route::post('/qr', [PagosController::class, 'qr'])->name('qr.actualizar');
    });

    Route::prefix('cliente')->name('cliente.')->group(function () {
        Route::get('/perfil', [ClientesController::class, 'propio'])->name('perfil');
        Route::put('/perfil', [ClientesController::class, 'actualizar'])->name('perfil.actualizar');
    });

    Route::get('/abogados/{id}/citas/disponibilidad', [CitasController::class, 'disponibilidadPublica'])->whereNumber('id')->name('abogados.citas.disponibilidad');
    Route::post('/abogados/{id}/citas', [CitasController::class, 'solicitar'])->whereNumber('id')->name('abogados.citas.store');
    Route::get('/citas', [CitasController::class, 'index'])->name('citas.index');
    Route::patch('/citas/{id}', [CitasController::class, 'actualizar'])->name('citas.actualizar');

    Route::prefix('casos/{id}')->name('casos.')->group(function () {
        Route::get('/mensajes', [ChatController::class, 'index'])->name('mensajes.index');
        Route::post('/mensajes', [ChatController::class, 'enviar'])->name('mensajes.store');
        Route::post('/mensajes/leidos', [ChatController::class, 'leidos'])->name('mensajes.leidos');
        Route::get('/mensajes/{mensaje}/archivo', [ChatController::class, 'archivo'])->name('mensajes.archivo');
        Route::put('/monto', [PagosController::class, 'acuerdo'])->name('monto');
        Route::get('/qr', [PagosController::class, 'verQr'])->name('qr');
        Route::get('/pagos', [PagosController::class, 'index'])->name('pagos.index');
        Route::post('/pagos', [PagosController::class, 'registrar'])->name('pagos.store');
        Route::patch('/pagos/{pago}', [PagosController::class, 'revisar'])->name('pagos.revisar');
        Route::get('/pagos/{pago}/comprobante', [PagosController::class, 'comprobante'])->name('pagos.comprobante');
    });

    Route::prefix('admin')->name('admin.')->group(function () {
        Route::get('/dashboard', [AdministracionController::class, 'dashboard'])->name('dashboard');
        Route::get('/abogados', [AdministracionController::class, 'abogados'])->name('abogados.index');
        Route::get('/abogados/{id}', [AdministracionController::class, 'abogadoDetalle'])->name('abogados.show');
        Route::patch('/abogados/{id}', [AdministracionController::class, 'decision'])->name('abogados.decision');
        Route::get('/abogados/{id}/documentos', [AdministracionController::class, 'documentos'])->name('abogados.documentos');
        Route::get('/documentos/{id}/archivo', [AdministracionController::class, 'documentoProfesional'])->name('documentos.archivo');
        Route::get('/usuarios', [AdministracionController::class, 'usuarios'])->name('usuarios.index');
        Route::patch('/usuarios/{id}', [AdministracionController::class, 'estadoUsuario'])->name('usuarios.estado');
        Route::get('/clientes/{id}', [AdministracionController::class, 'clienteDetalle'])->name('clientes.show');
        Route::patch('/documentos/{id}', [AdministracionController::class, 'revisarDocumento'])->name('documentos.estado');
        Route::get('/servicios', [AdministracionController::class, 'servicios'])->name('servicios.index');
        Route::patch('/servicios/{id}', [AdministracionController::class, 'cambiarServicio'])->name('servicios.estado');
        Route::get('/solicitudes', [AdministracionController::class, 'solicitudes'])->name('solicitudes.index');
        Route::get('/solicitudes/{id}', [AdministracionController::class, 'solicitudDetalle'])->name('solicitudes.show');
        Route::get('/solicitudes/{id}/conversacion', [AdministracionController::class, 'conversacionCaso'])->name('solicitudes.conversacion');
        Route::get('/chats', [AdministracionController::class, 'conversaciones'])->name('chats.index');
        Route::get('/solicitudes/{id}/llamadas', [AdministracionController::class, 'llamadasCaso'])->name('solicitudes.llamadas');
        Route::get('/solicitudes/{id}/mensajes/{mensaje}/archivo', [AdministracionController::class, 'archivoConversacion'])->name('solicitudes.archivo');
        Route::patch('/solicitudes/{id}', [AdministracionController::class, 'estadoSolicitud'])->name('solicitudes.estado');
        Route::get('/pagos', [AdministracionController::class, 'pagos'])->name('pagos.index');
        Route::get('/pagos/{id}/comprobante', [AdministracionController::class, 'comprobantePago'])->name('pagos.comprobante');
        Route::get('/resenas', [AdministracionController::class, 'resenas'])->name('resenas.index');
        Route::patch('/resenas/{id}', [AdministracionController::class, 'moderarResena'])->name('resenas.moderar');
        Route::get('/auditoria', [AdministracionController::class, 'auditoria'])->name('auditoria');
        Route::get('/citas', [CitasController::class, 'adminIndex'])->name('citas.index');
        Route::patch('/citas/{id}', [CitasController::class, 'adminCancelar'])->whereNumber('id')->name('citas.cancelar');
    });
});

Route::prefix('api')->name('api.')->middleware(['auth', 'active.account', 'throttle:300,1'])->group(function () {
    Route::get('/casos/{id}/llamadas', [LlamadasController::class, 'historial'])->whereNumber('id')->name('casos.llamadas.index');
    Route::post('/casos/{id}/llamadas', [LlamadasController::class, 'iniciar'])->whereNumber('id')->name('casos.llamadas.store');
    Route::get('/citas/{id}/llamadas', [LlamadasController::class, 'historialCita'])->whereNumber('id')->name('citas.llamadas.index');
    Route::post('/citas/{id}/llamadas', [LlamadasController::class, 'iniciarCita'])->whereNumber('id')->name('citas.llamadas.store');
    Route::prefix('llamadas')->name('llamadas.')->group(function () {
        Route::get('/entrantes', [LlamadasController::class, 'entrantes'])->name('entrantes');
        Route::post('/{llamada}/aceptar', [LlamadasController::class, 'aceptar'])->whereNumber('llamada')->name('aceptar');
        Route::post('/{llamada}/rechazar', [LlamadasController::class, 'rechazar'])->whereNumber('llamada')->name('rechazar');
        Route::post('/{llamada}/cancelar', [LlamadasController::class, 'cancelar'])->whereNumber('llamada')->name('cancelar');
        Route::post('/{llamada}/finalizar', [LlamadasController::class, 'finalizar'])->whereNumber('llamada')->name('finalizar');
        Route::get('/{llamada}/estado', [LlamadasController::class, 'estado'])->whereNumber('llamada')->name('estado');
        Route::post('/{llamada}/latido', [LlamadasController::class, 'heartbeat'])->whereNumber('llamada')->name('latido');
        Route::post('/{llamada}/conectada', [LlamadasController::class, 'conectada'])->whereNumber('llamada')->name('conectada');
        Route::get('/{llamada}/configuracion-ice', [LlamadasController::class, 'configurarIce'])->whereNumber('llamada')->name('configuracion-ice');
        Route::post('/{llamada}/senales', [LlamadasController::class, 'enviarSenal'])->whereNumber('llamada')->name('senales.store');
        Route::get('/{llamada}/senales', [LlamadasController::class, 'senales'])->whereNumber('llamada')->name('senales.index');
        Route::post('/{llamada}/senales/confirmar', [LlamadasController::class, 'confirmarSenales'])->whereNumber('llamada')->name('senales.confirmar');
    });
});

// Las rutas antiguas mantienen compatibilidad mediante redirección HTTP y no se usan en la interfaz.
Route::any('/{legacyPath}', function (Request $request, string $legacyPath) {
    $legacyMap = [
        'admin/dashboard.php' => 'administracion',
        'panel-cliente.php' => 'panel/cliente',
        'panel-abogado.php' => 'panel/abogado',
        'login.php' => 'acceso',
        'registro.php' => 'registro',
        'logout.php' => 'salir',
        'api-abogados.php' => 'api/abogados',
        'api-sesion.php' => 'api/sesion',
        'api-servicios.php' => 'api/servicios',
        'api-solicitudes.php' => 'api/solicitudes',
        'api-resenas.php' => 'api/resenas',
        'api-notificaciones.php' => 'api/notificaciones',
    ];

    if ($legacyPath === 'perfil-abogado.php') {
        $id = filter_var($request->query('id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $target = $id ? route('abogados.show', ['id' => $id], false) : '/#abogados';
        $query = $request->query();
        unset($query['id']);
        $suffix = http_build_query($query);
    } else {
        $targetPath = null;
        foreach ($legacyMap as $old => $new) {
            if ($legacyPath === $old || str_starts_with($legacyPath, $old.'/')) {
                $targetPath = $new.substr($legacyPath, strlen($old));
                break;
            }
        }
        abort_unless($targetPath !== null, 404);
        $target = '/'.$targetPath;
        $suffix = $request->getQueryString();
    }

    if ($suffix) $target .= (str_contains($target, '?') ? '&' : '?').$suffix;
    $status = in_array($request->method(), ['GET', 'HEAD'], true) ? 301 : 308;
    return redirect()->to($target, $status);
})->where('legacyPath', '.*\.php(?:/.*)?')->name('legacy.extension.redirect');
