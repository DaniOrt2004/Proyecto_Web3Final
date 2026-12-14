<?php

namespace App\Http\Controllers;

use App\Support\Avisos;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

class AdministracionController extends Controller
{
    private function autorizar(Request $request): void
    {
        abort_unless($request->user()?->rol === 'administrador' && $request->user()->estado === 'activo', 403);
    }

    private function audit(Request $request, string $type, string $entity, int $entityId, ?string $before = null, ?string $after = null, ?string $reason = null, ?int $lawyerId = null): void
    {
        $description = $entity === 'reseña'
            ? 'Moderación reseña #'.$entityId.': '.$after
            : trim($entity.' #'.$entityId.($reason ? ' · Motivo: '.$reason : ''));
        if ($entity === 'reseña' && $reason) $description .= ' · Motivo: '.$reason;
        $row = [
            'id_administrador' => (int) $request->user()->id_usuario,
            'id_abogado' => $lawyerId,
            'tipo_accion' => $type,
            'descripcion' => $description,
        ];
        foreach (['entidad_tipo' => $entity, 'entidad_id' => $entityId, 'estado_anterior' => $before, 'estado_nuevo' => $after, 'motivo' => $reason] as $column => $value) {
            if (Schema::hasColumn('acciones_admin', $column)) $row[$column] = $value;
        }
        $relatedColumn = ['cliente' => 'id_cliente', 'solicitud' => 'id_solicitud', 'servicio' => 'id_servicio', 'pago' => 'id_pago', 'reseña' => 'id_resena'][$entity] ?? null;
        if ($relatedColumn && Schema::hasColumn('acciones_admin', $relatedColumn)) $row[$relatedColumn] = $entityId;
        DB::table('acciones_admin')->insert($row);
    }

    private function term($query, Request $request, array $columns): void
    {
        if (!$request->filled('q')) return;
        $term = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], trim((string) $request->input('q'))).'%';
        $query->where(function ($sub) use ($columns, $term) {
            foreach ($columns as $column) $sub->orWhere($column, 'like', $term);
        });
    }

    public function dashboard(Request $request)
    {
        $this->autorizar($request);
        $paymentsAvailable = Schema::hasTable('pagos');
        $paymentCounts = $paymentsAvailable
            ? DB::table('pagos')->select('estado', DB::raw('COUNT(*) as total'))->groupBy('estado')->get()
            : collect();
        $confirmedAmount = $paymentsAvailable ? DB::table('pagos')->where('estado', 'confirmado')->sum('monto') : 0;
        $pendingAmount = $paymentsAvailable ? DB::table('pagos')->where('estado', 'pendiente')->sum('monto') : 0;
        $dateExpression = DB::connection()->getDriverName() === 'sqlite' ? "strftime('%Y-%m', fecha_solicitud)" : "DATE_FORMAT(fecha_solicitud, '%Y-%m')";
        $paymentDateExpression = DB::connection()->getDriverName() === 'sqlite' ? "strftime('%Y-%m', fecha_pago)" : "DATE_FORMAT(fecha_pago, '%Y-%m')";
        $confirmedChart = $paymentsAvailable
            ? DB::table('pagos')->selectRaw("{$paymentDateExpression} as periodo, SUM(CASE WHEN estado = 'confirmado' THEN monto ELSE 0 END) as confirmado, COUNT(*) as total")->where('fecha_pago', '>=', now()->subMonths(11)->startOfMonth())->groupBy('periodo')->orderBy('periodo')->get()
            : collect();
        $activity = DB::table('solicitudes')->selectRaw("{$dateExpression} as periodo, COUNT(*) as solicitudes")->where('fecha_solicitud', '>=', now()->subMonths(11)->startOfMonth())->groupBy('periodo')->orderBy('periodo')->get();
        $specialties = DB::table('abogado_especialidad as ae')->join('especialidades as e', 'e.id_especialidad', '=', 'ae.id_especialidad')->join('abogados as a', 'a.id_abogado', '=', 'ae.id_abogado')
            ->select('e.id_especialidad', 'e.nombre', DB::raw('COUNT(DISTINCT a.id_abogado) as total'))->groupBy('e.id_especialidad', 'e.nombre')->orderByDesc('total')->get();
        return response()->json([
            'usuarios' => DB::table('usuarios')->count(), 'clientes' => DB::table('clientes')->count(), 'abogados' => DB::table('abogados')->count(),
            'usuarios_por_estado' => DB::table('usuarios')->select('estado', DB::raw('COUNT(*) as total'))->groupBy('estado')->get(),
            'abogados_por_estado' => DB::table('abogados')->select('estado_aprobacion as estado', DB::raw('COUNT(*) as total'))->groupBy('estado_aprobacion')->get(),
            'servicios' => DB::table('servicios')->count(), 'servicios_por_estado' => DB::table('servicios')->select('estado', DB::raw('COUNT(*) as total'))->groupBy('estado')->get(),
            'solicitudes' => DB::table('solicitudes')->count(), 'solicitudes_por_estado' => DB::table('solicitudes')->select('estado', DB::raw('COUNT(*) as total'))->groupBy('estado')->get(),
            'resenas' => DB::table('resenas')->count(), 'calificacion_promedio' => round((float) DB::table('resenas')->avg('calificacion'), 2),
            'pagos_por_estado' => $paymentCounts, 'pagos_confirmados' => number_format((float) $confirmedAmount, 2, '.', ''), 'pagos_pendientes' => number_format((float) $pendingAmount, 2, '.', ''),
            'pagos_rechazados' => (int) ($paymentCounts->firstWhere('estado', 'rechazado')->total ?? 0),
            'actividad_solicitudes' => $activity, 'actividad_pagos' => $confirmedChart, 'abogados_por_especialidad' => $specialties,
            'especialidades_disponibles' => DB::table('especialidades')->orderBy('nombre')->get(['id_especialidad', 'nombre']),
            'abogados_disponibles' => DB::table('abogados as a')->join('usuarios as u', 'u.id_usuario', '=', 'a.id_usuario')->orderBy('u.apellido')->get(['a.id_abogado', 'u.nombre', 'u.apellido']),
            'metricas_actualizadas' => now()->toIso8601String(),
        ]);
    }

    public function abogados(Request $request)
    {
        $this->autorizar($request);
        $query = DB::table('abogados as a')->join('usuarios as u', 'u.id_usuario', '=', 'a.id_usuario')
            ->select('a.*', 'u.nombre', 'u.apellido', 'u.correo', 'u.estado as estado_usuario');
        if ($request->filled('estado')) $query->where('a.estado_aprobacion', $request->string('estado'));
        if ($request->filled('cuenta')) $query->where('u.estado', $request->string('cuenta'));
        if ($request->filled('ciudad')) $query->where('a.ciudad', 'like', '%'.trim((string) $request->input('ciudad')).'%');
        $this->term($query, $request, ['u.nombre', 'u.apellido', 'u.correo', 'a.numero_matricula', 'a.ciudad']);
        $page = $query->orderBy('u.apellido')->paginate(min(100, max(1, (int) $request->input('per_page', 30))));
        $specialties = DB::table('abogado_especialidad as ae')->join('especialidades as e', 'e.id_especialidad', '=', 'ae.id_especialidad')->whereIn('ae.id_abogado', $page->getCollection()->pluck('id_abogado'))->orderBy('e.nombre')->get(['ae.id_abogado', 'e.nombre'])->groupBy('id_abogado');
        $page->getCollection()->transform(function ($lawyer) use ($specialties) { $lawyer->especialidades = $specialties->get($lawyer->id_abogado, collect())->pluck('nombre'); return $lawyer; });
        return response()->json(['abogados' => $page]);
    }

    public function abogadoDetalle(Request $request, int $id)
    {
        $this->autorizar($request);
        $lawyer = DB::table('abogados as a')->join('usuarios as u', 'u.id_usuario', '=', 'a.id_usuario')->where('a.id_abogado', $id)
            ->select('a.*', 'u.nombre', 'u.apellido', 'u.correo', 'u.estado as estado_usuario')->first();
        abort_unless($lawyer, 404);
        $lawyer->especialidades = DB::table('abogado_especialidad as ae')->join('especialidades as e', 'e.id_especialidad', '=', 'ae.id_especialidad')->where('ae.id_abogado', $id)->orderBy('e.nombre')->get(['e.id_especialidad', 'e.nombre']);
        $lawyer->servicios = DB::table('servicios')->where('id_abogado', $id)->orderByDesc('fecha_publicacion')->get(['id_servicio', 'titulo', 'estado', 'precio_referencial', 'fecha_publicacion']);
        $lawyer->solicitudes = DB::table('solicitudes as sol')->join('servicios as s', 's.id_servicio', '=', 'sol.id_servicio')->where('s.id_abogado', $id)->orderByDesc('sol.fecha_solicitud')->limit(100)->get(['sol.id_solicitud', 'sol.estado', 'sol.monto_acordado', 'sol.fecha_solicitud', 's.titulo as servicio']);
        $lawyer->resenas = DB::table('resenas as r')->join('solicitudes as sol', 'sol.id_solicitud', '=', 'r.id_solicitud')->join('servicios as s', 's.id_servicio', '=', 'sol.id_servicio')->where('s.id_abogado', $id)->orderByDesc('r.fecha_resena')->limit(100)->get(['r.id_resena', 'r.calificacion', 'r.comentario', 'r.fecha_resena', 'sol.id_solicitud']);
        $lawyer->documentos = DB::table('documentos_abogado')->where('id_abogado', $id)->orderByDesc('fecha_subida')->get(['id_documento', 'tipo_documento', 'nombre_archivo', 'estado_revision', 'fecha_subida']);
        $this->audit($request, 'consultar_ficha_abogado', 'abogado', $id, null, null, 'Consulta de ficha desde el panel administrativo', $id);
        return response()->json(['abogado' => $lawyer]);
    }

    public function usuarios(Request $request)
    {
        $this->autorizar($request);
        $query = DB::table('usuarios')->select('id_usuario', 'nombre', 'apellido', 'correo', 'rol', 'estado', 'fecha_registro')->whereIn('rol', ['cliente', 'abogado']);
        if ($request->filled('rol')) $query->where('rol', (string) $request->input('rol'));
        if ($request->filled('estado')) $query->where('estado', (string) $request->input('estado'));
        $this->term($query, $request, ['nombre', 'apellido', 'correo']);
        return response()->json(['usuarios' => $query->orderBy('apellido')->paginate(min(100, max(1, (int) $request->input('per_page', 50))))]);
    }

    public function clienteDetalle(Request $request, int $id)
    {
        $this->autorizar($request);
        $client = DB::table('usuarios as u')->join('clientes as c', 'c.id_usuario', '=', 'u.id_usuario')->where('u.id_usuario', $id)
            ->select('u.id_usuario', 'u.nombre', 'u.apellido', 'u.correo', 'u.estado', 'u.fecha_registro', 'c.id_cliente', 'c.telefono', 'c.direccion')->first();
        abort_unless($client, 404);
        $client->solicitudes = DB::table('solicitudes as sol')->join('servicios as s', 's.id_servicio', '=', 'sol.id_servicio')->join('abogados as a', 'a.id_abogado', '=', 's.id_abogado')->join('usuarios as ua', 'ua.id_usuario', '=', 'a.id_usuario')
            ->where('sol.id_cliente', $client->id_cliente)->orderByDesc('sol.fecha_solicitud')->get(['sol.id_solicitud', 'sol.estado', 'sol.monto_acordado', 'sol.fecha_solicitud', 's.titulo as servicio', 'ua.nombre as abogado_nombre', 'ua.apellido as abogado_apellido']);
        $client->pagos = Schema::hasTable('pagos') ? DB::table('pagos as p')->join('solicitudes as sol', 'sol.id_solicitud', '=', 'p.id_solicitud')->where('p.id_cliente', $client->id_cliente)->orderByDesc('p.fecha_pago')->get(['p.id_pago', 'p.id_solicitud', 'p.monto', 'p.estado', 'p.fecha_pago', 'p.fecha_revision', 'sol.monto_acordado'])->map(function ($payment) { $payment->monto = number_format((float) $payment->monto, 2, '.', ''); $payment->monto_acordado = $payment->monto_acordado === null ? null : number_format((float) $payment->monto_acordado, 2, '.', ''); return $payment; }) : collect();
        $this->audit($request, 'consultar_ficha_cliente', 'cliente', (int) $client->id_cliente, null, null, 'Consulta de ficha desde el panel administrativo');
        return response()->json(['cliente' => $client]);
    }

    public function servicios(Request $request)
    {
        $this->autorizar($request);
        $query = DB::table('servicios as s')->join('abogados as a', 'a.id_abogado', '=', 's.id_abogado')->join('usuarios as u', 'u.id_usuario', '=', 'a.id_usuario')
            ->select('s.id_servicio', 's.id_abogado', 's.titulo', 's.descripcion', 's.precio_referencial', 's.estado', 's.fecha_publicacion', 'a.estado_aprobacion', 'u.nombre', 'u.apellido');
        if ($request->filled('estado')) $query->where('s.estado', (string) $request->input('estado'));
        if ($request->filled('abogado')) $query->where('s.id_abogado', (int) $request->input('abogado'));
        if ($request->filled('especialidad')) $query->whereExists(fn ($q) => $q->selectRaw('1')->from('abogado_especialidad as ae')->whereColumn('ae.id_abogado', 'a.id_abogado')->where('ae.id_especialidad', (int) $request->input('especialidad')));
        $this->term($query, $request, ['s.titulo', 's.descripcion', 'u.nombre', 'u.apellido']);
        return response()->json(['servicios' => $query->orderByDesc('s.fecha_publicacion')->paginate(50)]);
    }

    public function cambiarServicio(Request $request, int $id)
    {
        $this->autorizar($request);
        $data = $request->validate(['estado' => ['required', 'in:activo,inactivo'], 'motivo' => ['nullable', 'string', 'max:1000']]);
        return DB::transaction(function () use ($request, $id, $data) {
            $service = DB::table('servicios as s')->join('abogados as a', 'a.id_abogado', '=', 's.id_abogado')->join('usuarios as u', 'u.id_usuario', '=', 'a.id_usuario')->where('s.id_servicio', $id)->lockForUpdate()->select('s.estado', 's.id_abogado', 'a.estado_aprobacion', 'u.estado as usuario_estado')->first();
            abort_unless($service, 404);
            if ($data['estado'] === 'activo') abort_unless($service->estado_aprobacion === 'aprobado' && $service->usuario_estado === 'activo', 422, 'El abogado debe estar aprobado y activo.');
            DB::table('servicios')->where('id_servicio', $id)->update(['estado' => $data['estado']]);
            $this->audit($request, $data['estado'] === 'activo' ? 'habilitar' : 'deshabilitar', 'servicio', $id, $service->estado, $data['estado'], $data['motivo'] ?? null, (int) $service->id_abogado);
            return response()->json(['message' => 'Estado del servicio actualizado.']);
        });
    }

    public function solicitudes(Request $request)
    {
        $this->autorizar($request);
        $query = DB::table('solicitudes as sol')->join('clientes as c', 'c.id_cliente', '=', 'sol.id_cliente')->join('usuarios as uc', 'uc.id_usuario', '=', 'c.id_usuario')->join('servicios as s', 's.id_servicio', '=', 'sol.id_servicio')->join('abogados as a', 'a.id_abogado', '=', 's.id_abogado')->join('usuarios as ua', 'ua.id_usuario', '=', 'a.id_usuario')
            ->select('sol.id_solicitud', 'sol.estado', 'sol.fecha_solicitud', 'sol.monto_acordado', 's.titulo as servicio', 's.id_servicio', 's.id_abogado', 'uc.nombre as cliente_nombre', 'uc.apellido as cliente_apellido', 'ua.nombre as abogado_nombre', 'ua.apellido as abogado_apellido');
        if ($request->filled('estado')) $query->where('sol.estado', (string) $request->input('estado'));
        if ($request->filled('abogado')) $query->where('s.id_abogado', (int) $request->input('abogado'));
        if ($request->filled('especialidad')) $query->whereExists(fn ($q) => $q->selectRaw('1')->from('abogado_especialidad as ae')->whereColumn('ae.id_abogado', 'a.id_abogado')->where('ae.id_especialidad', (int) $request->input('especialidad')));
        if ($request->filled('desde')) $query->whereDate('sol.fecha_solicitud', '>=', $request->input('desde'));
        if ($request->filled('hasta')) $query->whereDate('sol.fecha_solicitud', '<=', $request->input('hasta'));
        $this->term($query, $request, ['s.titulo', 'uc.nombre', 'uc.apellido', 'ua.nombre', 'ua.apellido']);
        return response()->json(['solicitudes' => $query->orderByDesc('sol.fecha_solicitud')->paginate(50)]);
    }

    public function solicitudDetalle(Request $request, int $id)
    {
        $this->autorizar($request);
        $case = DB::table('solicitudes as sol')->join('clientes as c', 'c.id_cliente', '=', 'sol.id_cliente')->join('usuarios as uc', 'uc.id_usuario', '=', 'c.id_usuario')->join('servicios as s', 's.id_servicio', '=', 'sol.id_servicio')->join('abogados as a', 'a.id_abogado', '=', 's.id_abogado')->join('usuarios as ua', 'ua.id_usuario', '=', 'a.id_usuario')->where('sol.id_solicitud', $id)
            ->select('sol.id_solicitud', 'sol.estado', 'sol.fecha_solicitud', 'sol.mensaje', 'sol.monto_acordado', 's.id_servicio', 's.titulo as servicio', 's.precio_referencial', 'c.id_cliente', 'c.telefono as cliente_telefono', 'c.direccion as cliente_direccion', 'uc.id_usuario as id_cliente_usuario', 'uc.nombre as cliente_nombre', 'uc.apellido as cliente_apellido', 'uc.correo as cliente_correo', 'ua.id_usuario as id_abogado_usuario', 'a.id_abogado', 'a.ciudad as abogado_ciudad', 'a.numero_matricula', 'a.telefono_profesional', 'ua.nombre as abogado_nombre', 'ua.apellido as abogado_apellido', 'ua.correo as abogado_correo')->first();
        abort_unless($case, 404);
        $payments = Schema::hasTable('pagos') ? DB::table('pagos')->where('id_solicitud', $id)->orderByDesc('fecha_pago')->get(['id_pago', 'monto', 'estado', 'referencia', 'fecha_pago', 'fecha_revision']) : collect();
        return response()->json(['solicitud' => $case, 'pagos' => $payments, 'pagado' => number_format((float) $payments->where('estado', 'confirmado')->sum('monto'), 2, '.', ''), 'saldo' => $case->monto_acordado === null ? null : number_format(max(0, (float) $case->monto_acordado - (float) $payments->where('estado', 'confirmado')->sum('monto')), 2, '.', '')]);
    }

    /** Administrative access to private case content is explicit, reasoned and audited. */
    public function conversacionCaso(Request $request, int $id)
    {
        $this->autorizar($request);
        $data = $request->validate(['motivo' => ['required', 'string', 'min:3', 'max:1000']]);
        abort_unless(DB::table('solicitudes')->where('id_solicitud', $id)->exists(), 404);
        $messages = DB::table('mensajes as m')->join('usuarios as u', 'u.id_usuario', '=', 'm.id_remitente')
            ->where('m.id_solicitud', $id)->orderBy('m.id_mensaje')
            ->get(['m.id_mensaje', 'm.id_remitente', 'm.contenido', 'm.tipo', 'm.archivo_path', 'm.nombre_archivo', 'm.leido_at', 'm.fecha_envio', 'u.nombre', 'u.apellido']);
        $this->audit($request, 'consultar_conversacion', 'solicitud', $id, null, null, trim($data['motivo']));
        return response()->json(['mensajes' => $messages->map(function ($message) use ($id, $data) {
            $row = (array) $message;
            $hasFile = ! empty($row['archivo_path']);
            unset($row['archivo_path']);
            $row['archivo_url'] = $hasFile ? route('api.admin.solicitudes.archivo', ['id' => $id, 'mensaje' => $message->id_mensaje], false).'?motivo='.rawurlencode(trim($data['motivo'])) : null;
            return $row;
        })]);
    }

    /** List case conversations without exposing message bodies or file paths. */
    public function conversaciones(Request $request)
    {
        $this->autorizar($request);
        $query = DB::table('solicitudes as sol')
            ->join('servicios as s', 's.id_servicio', '=', 'sol.id_servicio')
            ->leftJoin('abogados as a', 'a.id_abogado', '=', 's.id_abogado')
            ->leftJoin('usuarios as ua', 'ua.id_usuario', '=', 'a.id_usuario')
            ->leftJoin('clientes as c', 'c.id_cliente', '=', 'sol.id_cliente')
            ->leftJoin('usuarios as uc', 'uc.id_usuario', '=', 'c.id_usuario')
            ->whereExists(fn ($sub) => $sub->selectRaw('1')->from('mensajes as m')->whereColumn('m.id_solicitud', 'sol.id_solicitud'))
            ->select('sol.id_solicitud', 'sol.estado', 'sol.fecha_solicitud', 'sol.monto_acordado', 's.titulo as servicio',
                'uc.nombre as cliente_nombre', 'uc.apellido as cliente_apellido', 'ua.nombre as abogado_nombre', 'ua.apellido as abogado_apellido')
            ->selectSub(fn ($sub) => $sub->from('mensajes as m')->whereColumn('m.id_solicitud', 'sol.id_solicitud')->selectRaw('COUNT(*)'), 'total_mensajes')
            ->selectSub(fn ($sub) => $sub->from('mensajes as m')->whereColumn('m.id_solicitud', 'sol.id_solicitud')->selectRaw('MAX(fecha_envio)'), 'ultimo_mensaje_at');
        $this->term($query, $request, ['sol.id_solicitud', 's.titulo', 'uc.nombre', 'uc.apellido', 'ua.nombre', 'ua.apellido']);
        if ($request->filled('estado')) $query->where('sol.estado', (string) $request->input('estado'));
        return response()->json(['chats' => $query->orderByDesc('ultimo_mensaje_at')->paginate(min(100, max(1, (int) $request->input('per_page', 30))))]);
    }

    public function archivoConversacion(Request $request, int $id, int $mensaje)
    {
        $this->autorizar($request);
        $data = $request->validate(['motivo' => ['required', 'string', 'min:3', 'max:1000']]);
        $message = DB::table('mensajes')->where('id_solicitud', $id)->where('id_mensaje', $mensaje)->first();
        abort_unless($message && $message->archivo_path && Storage::disk('private')->exists($message->archivo_path), 404);
        $this->audit($request, 'descargar_archivo_caso', 'solicitud', $id, null, null, trim($data['motivo']));
        return $message->tipo === 'imagen'
            ? Storage::disk('private')->response($message->archivo_path, $message->nombre_archivo, ['Content-Disposition' => 'inline', 'X-Content-Type-Options' => 'nosniff'])
            : Storage::disk('private')->download($message->archivo_path, $message->nombre_archivo, ['X-Content-Type-Options' => 'nosniff']);
    }

    public function llamadasCaso(Request $request, int $id)
    {
        $this->autorizar($request);
        $data = $request->validate(['motivo' => ['required', 'string', 'min:3', 'max:1000']]);
        abort_unless(DB::table('solicitudes')->where('id_solicitud', $id)->exists(), 404);
        $callFields = ['l.id_llamada', 'l.estado', 'l.iniciada_at', 'l.aceptada_at', 'l.conectada_at', 'l.finalizada_at', 'l.duracion_segundos', 'ui.nombre as iniciador_nombre', 'ui.apellido as iniciador_apellido', 'ur.nombre as receptor_nombre', 'ur.apellido as receptor_apellido'];
        if (Schema::hasTable('llamadas') && Schema::hasColumn('llamadas', 'medio')) $callFields[] = 'l.medio';
        $calls = Schema::hasTable('llamadas')
            ? DB::table('llamadas as l')->join('usuarios as ui', 'ui.id_usuario', '=', 'l.id_iniciador')->join('usuarios as ur', 'ur.id_usuario', '=', 'l.id_receptor')->where('l.id_solicitud', $id)->orderByDesc('l.iniciada_at')->get($callFields)
            : collect();
        $this->audit($request, 'consultar_llamadas', 'solicitud', $id, null, null, trim($data['motivo']));
        return response()->json(['llamadas' => $calls, 'audio_grabado' => false]);
    }

    public function documentoProfesional(Request $request, int $id)
    {
        $this->autorizar($request);
        $data = $request->validate(['motivo' => ['required', 'string', 'min:3', 'max:1000']]);
        $document = DB::table('documentos_abogado')->where('id_documento', $id)->first();
        abort_unless($document && Storage::disk('private')->exists($document->ruta_archivo), 404);
        $this->audit($request, 'consultar_documento_profesional', 'documento_profesional', $id, null, null, trim($data['motivo']), (int) $document->id_abogado);
        return Storage::disk('private')->response($document->ruta_archivo, $document->nombre_archivo, ['X-Content-Type-Options' => 'nosniff']);
    }

    public function estadoSolicitud(Request $request, int $id)
    {
        $this->autorizar($request);
        $data = $request->validate(['estado' => ['required', 'in:aceptada,rechazada,finalizada,cancelada'], 'motivo' => ['required', 'string', 'min:3', 'max:1000']]);
        return DB::transaction(function () use ($request, $id, $data) {
            $case = DB::table('solicitudes as sol')->join('clientes as c', 'c.id_cliente', '=', 'sol.id_cliente')->join('servicios as s', 's.id_servicio', '=', 'sol.id_servicio')->join('abogados as a', 'a.id_abogado', '=', 's.id_abogado')->where('sol.id_solicitud', $id)->lockForUpdate()->select('sol.*', 'c.id_usuario as cliente_user', 'a.id_abogado')->first();
            abort_unless($case, 404);
            $allowed = ($case->estado === 'pendiente' && in_array($data['estado'], ['aceptada', 'rechazada', 'cancelada'], true)) || ($case->estado === 'aceptada' && in_array($data['estado'], ['finalizada', 'cancelada'], true));
            abort_unless($allowed, 422, 'Transición de estado no permitida.');
            if ($data['estado'] === 'cancelada' && Schema::hasTable('llamadas')) abort_if(DB::table('llamadas')->where('id_solicitud', $id)->whereIn('estado', ['ringing', 'accepted'])->exists(), 422, 'Finaliza la llamada activa antes de cancelar el caso.');
            if ($data['estado'] === 'finalizada' && Schema::hasTable('llamadas')) abort_if(DB::table('llamadas')->where('id_solicitud', $id)->whereIn('estado', ['ringing', 'accepted'])->exists(), 422, 'Finaliza la llamada de voz antes de cerrar el caso.');
            if ($data['estado'] === 'finalizada' && $case->monto_acordado !== null && Schema::hasTable('pagos')) {
                $confirmedCents = (int) round((float) DB::table('pagos')->where('id_solicitud', $id)->where('estado', 'confirmado')->sum('monto') * 100);
                abort_if($confirmedCents < (int) round((float) $case->monto_acordado * 100), 422, 'Confirma todos los pagos antes de finalizar el servicio.');
            }
            DB::table('solicitudes')->where('id_solicitud', $id)->update(['estado' => $data['estado']]);
            $this->audit($request, 'cambiar_estado', 'solicitud', $id, $case->estado, $data['estado'], $data['motivo'], (int) $case->id_abogado);
            $type = match ($data['estado']) { 'aceptada' => 'solicitud_aceptada', 'rechazada' => 'solicitud_rechazada', 'cancelada' => 'caso_cancelado', default => 'caso_finalizado' };
            $message = match ($data['estado']) { 'aceptada' => 'El administrador actualizó tu solicitud a aceptada.', 'rechazada' => 'El administrador rechazó tu solicitud.', 'cancelada' => 'El administrador canceló el trabajo.', default => 'El administrador finalizó el caso.' };
            Avisos::enviar((int) $case->cliente_user, $type, $message, ['id_solicitud' => $id]);
            $lawyerUser = (int) DB::table('abogados')->where('id_abogado', $case->id_abogado)->value('id_usuario');
            Avisos::enviar($lawyerUser, 'caso_estado_actualizado', 'El administrador actualizó el estado de un caso.', ['id_solicitud' => $id]);
            return response()->json(['message' => 'Estado de la solicitud actualizado.']);
        });
    }

    public function pagos(Request $request)
    {
        $this->autorizar($request);
        abort_unless(Schema::hasTable('pagos'), 404, 'El módulo de pagos requiere la migración incremental de pagos.');
        $query = DB::table('pagos as p')->leftJoin('solicitudes as sol', 'sol.id_solicitud', '=', 'p.id_solicitud')->leftJoin('clientes as c', 'c.id_cliente', '=', 'p.id_cliente')->leftJoin('usuarios as uc', 'uc.id_usuario', '=', 'c.id_usuario')->leftJoin('servicios as s', 's.id_servicio', '=', 'sol.id_servicio')->leftJoin('abogados as a', 'a.id_abogado', '=', 's.id_abogado')->leftJoin('usuarios as ua', 'ua.id_usuario', '=', 'a.id_usuario')
            ->select('p.id_pago', 'p.id_solicitud', 'p.monto', 'p.estado', 'p.referencia', 'p.fecha_pago', 'p.fecha_revision', 'sol.monto_acordado', 'uc.nombre as cliente_nombre', 'uc.apellido as cliente_apellido', 'ua.nombre as abogado_nombre', 'ua.apellido as abogado_apellido', 's.titulo as servicio');
        if ($request->filled('estado')) $query->where('p.estado', $request->input('estado'));
        if ($request->filled('desde')) $query->whereDate('p.fecha_pago', '>=', $request->input('desde'));
        if ($request->filled('hasta')) $query->whereDate('p.fecha_pago', '<=', $request->input('hasta'));
        if ($request->filled('abogado')) $query->where('a.id_abogado', (int) $request->input('abogado'));
        if ($request->filled('cliente')) $query->where('c.id_cliente', (int) $request->input('cliente'));
        $this->term($query, $request, ['uc.nombre', 'uc.apellido', 'ua.nombre', 'ua.apellido', 'p.referencia', 's.titulo']);
        $page = $query->orderByDesc('p.fecha_pago')->paginate(50);
        $page->getCollection()->transform(fn ($p) => [...(array) $p, 'comprobante_url' => route('api.admin.pagos.comprobante', ['id' => $p->id_pago], false)]);
        $summary = DB::table('pagos')->selectRaw('COUNT(*) as total, SUM(CASE WHEN estado = \'pendiente\' THEN 1 ELSE 0 END) as pendientes, SUM(CASE WHEN estado = \'confirmado\' THEN 1 ELSE 0 END) as confirmados, SUM(CASE WHEN estado = \'rechazado\' THEN 1 ELSE 0 END) as rechazados, COALESCE(SUM(CASE WHEN estado = \'confirmado\' THEN monto ELSE 0 END), 0) as importe_confirmado')->first();
        return response()->json(['pagos' => $page, 'resumen' => $summary]);
    }

    public function comprobantePago(Request $request, int $id)
    {
        $this->autorizar($request);
        $payment = DB::table('pagos')->where('id_pago', $id)->first();
        abort_unless($payment && Storage::disk('private')->exists($payment->comprobante_path), 404);
        $this->audit($request, 'consultar_comprobante', 'pago', $id, null, null, 'Consulta de comprobante desde el panel administrativo');
        return Storage::disk('private')->download($payment->comprobante_path);
    }

    public function resenas(Request $request)
    {
        $this->autorizar($request);
        $driver = DB::connection()->getDriverName();
        $hiddenText = $driver === 'sqlite' ? "('Moderación reseña #' || r.id_resena || ': oculta%')" : "CONCAT('Moderación reseña #', r.id_resena, ': oculta%')";
        $visibleText = $driver === 'sqlite' ? "('Moderación reseña #' || r.id_resena || ': visible%')" : "CONCAT('Moderación reseña #', r.id_resena, ': visible%')";
        $hiddenMax = "COALESCE((SELECT MAX(h.id_accion) FROM acciones_admin h WHERE h.tipo_accion = 'eliminar' AND h.descripcion LIKE {$hiddenText}), 0)";
        $visibleMax = "COALESCE((SELECT MAX(v.id_accion) FROM acciones_admin v WHERE v.tipo_accion = 'habilitar' AND v.descripcion LIKE {$visibleText}), 0)";
        $query = DB::table('resenas as r')->join('solicitudes as sol', 'sol.id_solicitud', '=', 'r.id_solicitud')->join('servicios as s', 's.id_servicio', '=', 'sol.id_servicio')->join('abogados as a', 'a.id_abogado', '=', 's.id_abogado')->join('clientes as c', 'c.id_cliente', '=', 'sol.id_cliente')->join('usuarios as u', 'u.id_usuario', '=', 'c.id_usuario')
            ->select('r.id_resena', 'r.id_solicitud', 'r.calificacion', 'r.comentario', 'r.fecha_resena', 's.titulo as servicio', 'a.id_abogado', 'u.nombre as cliente_nombre', 'u.apellido as cliente_apellido')
            ->selectRaw("CASE WHEN {$hiddenMax} > {$visibleMax} THEN 'oculta' ELSE 'visible' END AS estado_moderacion");
        if ($request->filled('abogado')) $query->where('a.id_abogado', (int) $request->input('abogado'));
        if ($request->filled('calificacion')) $query->where('r.calificacion', (int) $request->input('calificacion'));
        if ($request->input('estado') === 'oculta') $query->whereRaw("{$hiddenMax} > {$visibleMax}");
        elseif ($request->input('estado') === 'visible') $query->whereRaw("{$hiddenMax} <= {$visibleMax}");
        return response()->json(['resenas' => $query->orderByDesc('r.fecha_resena')->paginate(50)]);
    }

    public function moderarResena(Request $request, int $id)
    {
        $this->autorizar($request);
        $data = $request->validate(['estado_moderacion' => ['required', 'in:visible,oculta'], 'motivo' => ['required', 'string', 'min:3', 'max:1000']]);
        $review = DB::table('resenas as r')->join('solicitudes as sol', 'sol.id_solicitud', '=', 'r.id_solicitud')->join('servicios as s', 's.id_servicio', '=', 'sol.id_servicio')->where('r.id_resena', $id)->select('r.id_resena', 's.id_abogado')->first();
        abort_unless($review, 404);
        $current = DB::table('acciones_admin')->whereIn('tipo_accion', ['eliminar', 'habilitar'])->where('descripcion', 'like', 'Moderación reseña #'.$id.'%')->orderByDesc('id_accion')->value('tipo_accion');
        $before = $current === 'eliminar' ? 'oculta' : 'visible';
        $next = $data['estado_moderacion'];
        $description = 'Reseña #'.$id.' · Moderación: '.$next;
        DB::transaction(function () use ($request, $review, $id, $next, $before, $data) {
            $this->audit($request, $next === 'oculta' ? 'eliminar' : 'habilitar', 'reseña', $id, $before, $next, $data['motivo'], (int) $review->id_abogado);
        });
        return response()->json(['message' => $next === 'oculta' ? 'Reseña ocultada del perfil público.' : 'Reseña restaurada en el perfil público.']);
    }

    public function decision(Request $request, int $id)
    {
        $this->autorizar($request);
        $data = $request->validate(['estado_aprobacion' => ['required', 'in:aprobado,rechazado'], 'motivo' => ['nullable', 'string', 'max:1000']]);
        if ($data['estado_aprobacion'] === 'rechazado') $request->validate(['motivo' => ['required', 'string', 'min:3', 'max:1000']]);
        return DB::transaction(function () use ($request, $id, $data) {
            $lawyer = DB::table('abogados')->where('id_abogado', $id)->lockForUpdate()->first();
            abort_unless($lawyer, 404);
            DB::table('abogados')->where('id_abogado', $id)->update(['estado_aprobacion' => $data['estado_aprobacion'], 'fecha_aprobacion' => $data['estado_aprobacion'] === 'aprobado' ? now() : null]);
            $this->audit($request, $data['estado_aprobacion'] === 'aprobado' ? 'aprobar' : 'rechazar', 'abogado', $id, $lawyer->estado_aprobacion, $data['estado_aprobacion'], $data['motivo'] ?? null, $id);
            $userId = (int) DB::table('abogados')->where('id_abogado', $id)->value('id_usuario');
            Avisos::enviar($userId, 'estado_abogado', 'El administrador actualizó tu estado profesional a: '.$data['estado_aprobacion'].'.');
            return response()->json(['message' => 'Estado profesional actualizado.']);
        });
    }

    public function estadoUsuario(Request $request, int $id)
    {
        $this->autorizar($request);
        $data = $request->validate(['estado' => ['required', 'in:activo,inactivo'], 'motivo' => ['nullable', 'string', 'max:1000']]);
        abort_if((int) $request->user()->id_usuario === $id, 422, 'No puedes desactivar tu propia cuenta.');
        $target = DB::table('usuarios')->where('id_usuario', $id)->first();
        abort_unless($target && $target->rol !== 'administrador', 404);
        DB::transaction(function () use ($request, $id, $target, $data) {
            DB::table('usuarios')->where('id_usuario', $id)->update(['estado' => $data['estado']]);
            $lawyerId = DB::table('abogados')->where('id_usuario', $id)->value('id_abogado');
            $this->audit($request, $data['estado'] === 'activo' ? 'habilitar' : 'deshabilitar', $target->rol === 'abogado' ? 'abogado' : 'cliente', $id, $target->estado, $data['estado'], $data['motivo'] ?? null, $lawyerId ? (int) $lawyerId : null);
        });
        return response()->json(['message' => 'Estado de cuenta actualizado.']);
    }

    public function documentos(Request $request, int $id)
    {
        $this->autorizar($request);
        $docs = DB::table('documentos_abogado as d')->join('abogados as a', 'a.id_abogado', '=', 'd.id_abogado')->join('usuarios as u', 'u.id_usuario', '=', 'a.id_usuario')->where('d.id_abogado', $id)->orderByDesc('d.fecha_subida')->get(['d.id_documento', 'd.tipo_documento', 'd.nombre_archivo', 'd.estado_revision', 'd.fecha_subida', 'u.nombre', 'u.apellido'])->map(fn ($doc) => [...(array) $doc, 'url' => route('api.admin.documentos.archivo', ['id' => $doc->id_documento], false)]);
        return response()->json(['documentos' => $docs]);
    }

    public function revisarDocumento(Request $request, int $id)
    {
        $this->autorizar($request);
        $data = $request->validate(['estado_revision' => ['required', 'in:aprobado,rechazado'], 'motivo' => ['nullable', 'string', 'max:1000']]);
        $document = DB::table('documentos_abogado')->where('id_documento', $id)->first();
        abort_unless($document, 404);
        DB::transaction(function () use ($request, $id, $document, $data) {
            DB::table('documentos_abogado')->where('id_documento', $id)->update(['estado_revision' => $data['estado_revision']]);
            $this->audit($request, $data['estado_revision'] === 'aprobado' ? 'aprobar' : 'rechazar', 'documento_profesional', $id, $document->estado_revision, $data['estado_revision'], $data['motivo'] ?? null, (int) $document->id_abogado);
            $lawyerUser = DB::table('abogados')->where('id_abogado', $document->id_abogado)->value('id_usuario');
            Avisos::enviar((int) $lawyerUser, 'documento_revisado', 'El estado de un documento profesional fue actualizado.', ['id_documento' => $id]);
        });
        return response()->json(['message' => 'Documento revisado.']);
    }

    public function auditoria(Request $request)
    {
        $this->autorizar($request);
        $query = DB::table('acciones_admin as a')->join('usuarios as u', 'u.id_usuario', '=', 'a.id_administrador')->leftJoin('abogados as ab', 'ab.id_abogado', '=', 'a.id_abogado')
            ->select('a.id_accion', 'a.id_administrador', 'u.nombre as administrador_nombre', 'u.apellido as administrador_apellido', 'a.id_abogado', 'a.tipo_accion', 'a.descripcion', 'a.fecha_accion');
        foreach (['tipo_accion', 'id_administrador', 'id_abogado'] as $key) if ($request->filled($key)) $query->where('a.'.$key, $request->input($key));
        if ($request->filled('desde')) $query->whereDate('a.fecha_accion', '>=', $request->input('desde'));
        if ($request->filled('hasta')) $query->whereDate('a.fecha_accion', '<=', $request->input('hasta'));
        $this->term($query, $request, ['u.nombre', 'u.apellido', 'a.tipo_accion', 'a.descripcion']);
        foreach (['entidad_tipo', 'entidad_id', 'estado_anterior', 'estado_nuevo', 'motivo'] as $column) if (Schema::hasColumn('acciones_admin', $column)) $query->addSelect('a.'.$column);
        return response()->json(['acciones' => $query->orderByDesc('a.fecha_accion')->orderByDesc('a.id_accion')->paginate(50)]);
    }
}
