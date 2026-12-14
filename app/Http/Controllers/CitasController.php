<?php

namespace App\Http\Controllers;

use App\Support\Avisos;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class CitasController extends Controller
{
    private function requireTables(): void
    {
        abort_unless(Schema::hasTable('citas'), 503, 'La agenda todavía no está habilitada.');
    }

    private function participante(Request $request, int $id): object
    {
        $this->requireTables();
        $userId = (int) $request->user()->id_usuario;
        $query = DB::table('citas as c')->join('clientes as cl', 'cl.id_cliente', '=', 'c.id_cliente')
            ->join('usuarios as uc', 'uc.id_usuario', '=', 'cl.id_usuario')
            ->join('abogados as a', 'a.id_abogado', '=', 'c.id_abogado')->join('usuarios as ua', 'ua.id_usuario', '=', 'a.id_usuario')
            ->where('c.id_cita', $id)->where(fn ($q) => $q->where('cl.id_usuario', $userId)->orWhere('a.id_usuario', $userId));
        $appointment = $query->select('c.*', 'cl.id_usuario as cliente_user', 'a.id_usuario as abogado_user', 'uc.estado as cliente_estado', 'ua.estado as abogado_estado', 'a.estado_aprobacion')->first();
        abort_unless($appointment, 404, 'Cita no disponible.');
        abort_unless(in_array($request->user()->rol, ['cliente', 'abogado'], true), 403);
        abort_unless($appointment->cliente_estado === 'activo' && $appointment->abogado_estado === 'activo' && $appointment->estado_aprobacion === 'aprobado', 403, 'Una de las cuentas ya no puede participar.');
        return $appointment;
    }

    private function notifyParticipants(object $appointment, string $type, string $message): void
    {
        $details = ['id_cita' => (int) $appointment->id_cita];
        if ($appointment->id_solicitud) $details['id_solicitud'] = (int) $appointment->id_solicitud;
        Avisos::enviar((int) $appointment->cliente_user, $type, $message, $details);
        Avisos::enviar((int) $appointment->abogado_user, $type, $message, $details);
    }

    public function solicitar(Request $request, int $id)
    {
        $this->requireTables();
        abort_unless($request->user()->rol === 'cliente', 403);
        $data = $request->validate([
            'motivo' => ['required', 'string', 'min:5', 'max:3000'],
            'id_solicitud' => ['nullable', 'integer', 'min:1'],
            'id_servicio' => ['nullable', 'integer', 'min:1'],
        ]);
        abort_if((bool) ($data['id_solicitud'] ?? null) === (bool) ($data['id_servicio'] ?? null), 422, 'Vincula un caso activo o selecciona un servicio para abrir el chat y los pagos al aprobar la cita.');
        $client = DB::table('clientes')->where('id_usuario', $request->user()->id_usuario)->first();
        abort_unless($client, 403);
        return DB::transaction(function () use ($request, $id, $data, $client) {
            DB::table('clientes')->where('id_cliente', $client->id_cliente)->lockForUpdate()->first();
            $lawyer = DB::table('abogados as a')->join('usuarios as u', 'u.id_usuario', '=', 'a.id_usuario')->where('a.id_abogado', $id)->where('a.estado_aprobacion', 'aprobado')->where('u.estado', 'activo')->select('a.*', 'u.id_usuario')->lockForUpdate()->first();
            abort_unless($lawyer, 404, 'Abogado no disponible.');
            $caseId = null;
            if (! empty($data['id_solicitud'])) {
                $caseId = (int) $data['id_solicitud'];
                abort_unless(DB::table('solicitudes as sol')->join('servicios as s', 's.id_servicio', '=', 'sol.id_servicio')->where('sol.id_solicitud', $caseId)->where('sol.id_cliente', $client->id_cliente)->where('s.id_abogado', $id)->whereIn('sol.estado', ['pendiente', 'aceptada'])->exists(), 422, 'El caso seleccionado no está activo o no corresponde a esta consulta.');
            } else {
                $service = DB::table('servicios')->where('id_servicio', $data['id_servicio'])->where('id_abogado', $id)->where('estado', 'activo')->lockForUpdate()->first();
                abort_unless($service, 404, 'El servicio seleccionado no está disponible para este abogado.');
                $existingActiveCase = DB::table('solicitudes as sol')->join('servicios as s', 's.id_servicio', '=', 'sol.id_servicio')
                    ->where('sol.id_cliente', $client->id_cliente)->where('s.id_abogado', $id)->whereIn('sol.estado', ['pendiente', 'aceptada'])->exists();
                abort_if($existingActiveCase, 422, 'Ya existe un caso activo con este abogado. Selecciónalo para vincular la cita.');
                $caseId = DB::table('solicitudes')->insertGetId([
                    'id_cliente' => $client->id_cliente,
                    'id_servicio' => $service->id_servicio,
                    'mensaje' => trim($data['motivo']),
                    'estado' => 'pendiente',
                ]);
                Avisos::enviar((int) $lawyer->id_usuario, 'solicitud_nueva', 'Recibiste una nueva solicitud de servicio vinculada a una cita.', ['id_solicitud' => $caseId]);
            }
            $appointmentId = DB::table('citas')->insertGetId([
                'id_cliente' => $client->id_cliente, 'id_abogado' => $id, 'id_solicitud' => $caseId,
                'fecha_hora_inicio' => null, 'fecha_hora_fin' => null,
                'motivo' => trim($data['motivo']), 'estado' => 'pendiente',
            ]);
            Avisos::enviar((int) $lawyer->id_usuario, 'cita_solicitada', 'Tienes una nueva solicitud de consulta.', ['id_cita' => $appointmentId, 'id_solicitud' => $caseId]);
            return response()->json(['message' => 'Solicitud de consulta enviada. Al confirmarla, se habilitarán el chat, las llamadas y los pagos del caso.', 'id_cita' => $appointmentId, 'id_solicitud' => $caseId, 'estado' => 'pendiente'], 201);
        });
    }

    public function index(Request $request)
    {
        $this->requireTables();
        abort_unless(in_array($request->user()->rol, ['cliente', 'abogado'], true), 403);
        $userId = (int) $request->user()->id_usuario;
        $appointments = DB::table('citas as c')->join('clientes as cl', 'cl.id_cliente', '=', 'c.id_cliente')->join('usuarios as uc', 'uc.id_usuario', '=', 'cl.id_usuario')
            ->join('abogados as a', 'a.id_abogado', '=', 'c.id_abogado')->join('usuarios as ua', 'ua.id_usuario', '=', 'a.id_usuario')
            ->where(fn ($q) => $q->where('cl.id_usuario', $userId)->orWhere('a.id_usuario', $userId))
            ->orderByDesc('c.created_at')->get(['c.id_cita', 'c.id_cliente', 'c.id_abogado', 'c.id_solicitud', 'c.motivo', 'c.estado', 'c.motivo_respuesta', 'c.created_at', 'c.updated_at', 'cl.id_usuario as cliente_user', 'a.id_usuario as abogado_user', 'uc.nombre as cliente_nombre', 'uc.apellido as cliente_apellido', 'ua.nombre as abogado_nombre', 'ua.apellido as abogado_apellido', 'a.ciudad']);
        $ids = $appointments->pluck('id_cita')->all();
        $calls = Schema::hasTable('llamadas') && Schema::hasColumn('llamadas', 'id_cita') && $ids ? DB::table('llamadas')->whereIn('id_cita', $ids)->orderByDesc('id_llamada')->get()->groupBy('id_cita') : collect();
        $appointments = $appointments->map(function ($item) use ($calls, $request) {
            $isClient = (int) $item->cliente_user === (int) $request->user()->id_usuario;
            $item->contacto = $isClient ? $item->abogado_nombre.' '.$item->abogado_apellido : $item->cliente_nombre.' '.$item->cliente_apellido;
            $item->llamadas = ($calls->get($item->id_cita) ?? collect())->map(fn ($call) => [
                'id_llamada' => $call->id_llamada, 'estado' => $call->estado, 'iniciada_at' => $call->iniciada_at,
                'duracion_segundos' => $call->duracion_segundos,
            ])->values();
            unset($item->cliente_user, $item->abogado_user, $item->cliente_nombre, $item->cliente_apellido, $item->abogado_nombre, $item->abogado_apellido);
            return $item;
        });
        return response()->json(['citas' => $appointments]);
    }

    public function actualizar(Request $request, int $id)
    {
        $appointment = $this->participante($request, $id);
        $data = $request->validate([
            'accion' => ['required', 'string', 'in:confirmar,rechazar,cancelar,realizada'],
            'motivo' => ['nullable', 'string', 'max:1000'],
        ]);
        $userId = (int) $request->user()->id_usuario;
        $isLawyer = (int) $appointment->abogado_user === $userId;
        $action = $data['accion'];
        $changes = null;
        $noticeType = 'cita_actualizada';
        $noticeText = 'La cita fue actualizada.';
        if ($action === 'confirmar') {
            abort_unless($isLawyer && $appointment->estado === 'pendiente', 409);
            $changes = ['estado' => 'confirmada', 'motivo_respuesta' => $data['motivo'] ?? null]; $noticeType = 'cita_confirmada'; $noticeText = 'El abogado confirmó tu solicitud de consulta.';
        } elseif ($action === 'rechazar') {
            abort_unless($isLawyer && $appointment->estado === 'pendiente', 409);
            abort_unless(trim($data['motivo'] ?? '') !== '', 422, 'Indica el motivo del rechazo.');
            $changes = ['estado' => 'rechazada', 'motivo_respuesta' => trim($data['motivo'])]; $noticeType = 'cita_rechazada'; $noticeText = 'El abogado rechazó tu cita.';
        } elseif ($action === 'cancelar') {
            abort_unless(in_array($appointment->estado, ['pendiente', 'confirmada', 'propuesta'], true), 409);
            if ($isLawyer) abort_unless(trim($data['motivo'] ?? '') !== '', 422, 'Indica el motivo de la cancelación.');
            $changes = ['estado' => 'cancelada', 'motivo_respuesta' => trim($data['motivo'] ?? '') ?: ($isLawyer ? 'Cancelada por el abogado' : 'Cancelada por el cliente')];
            $noticeType = 'cita_cancelada'; $noticeText = $isLawyer ? 'El abogado canceló la cita.' : 'El cliente canceló la cita.';
        } else {
            abort_unless($isLawyer && $appointment->estado === 'confirmada', 409);
            $changes = ['estado' => 'realizada']; $noticeType = 'cita_realizada'; $noticeText = 'La cita se marcó como realizada.';
        }
        return DB::transaction(function () use ($request, $appointment, $id, $changes, $noticeType, $noticeText) {
            DB::table('clientes')->where('id_cliente', $appointment->id_cliente)->lockForUpdate()->first();
            DB::table('abogados')->where('id_abogado', $appointment->id_abogado)->lockForUpdate()->first();
            $locked = DB::table('citas')->where('id_cita', $id)->lockForUpdate()->first();
            abort_unless($locked && $locked->estado === $appointment->estado, 409, 'La cita cambió; actualiza la agenda.');
            if ($appointment->id_solicitud && in_array($changes['estado'], ['confirmada', 'rechazada'], true)) {
                $linkedCase = DB::table('solicitudes as sol')->join('servicios as s', 's.id_servicio', '=', 'sol.id_servicio')
                    ->where('sol.id_solicitud', $appointment->id_solicitud)->where('sol.id_cliente', $appointment->id_cliente)->where('s.id_abogado', $appointment->id_abogado)
                    ->select('sol.id_solicitud', 'sol.estado')->lockForUpdate()->first();
                abort_unless($linkedCase, 409, 'El caso vinculado a esta cita ya no está disponible.');
                if ($changes['estado'] === 'confirmada') abort_unless(in_array($linkedCase->estado, ['pendiente', 'aceptada'], true), 409, 'El caso vinculado ya fue rechazado o finalizado.');
                if ($linkedCase->estado === 'pendiente') {
                    $caseState = $changes['estado'] === 'confirmada' ? 'aceptada' : 'rechazada';
                    DB::table('solicitudes')->where('id_solicitud', $linkedCase->id_solicitud)->update(['estado' => $caseState]);
                    $caseNotice = $caseState === 'aceptada' ? 'El abogado aceptó tu caso. Ya puedes abrir el chat y los pagos.' : 'El abogado rechazó la solicitud vinculada a la cita.';
                    Avisos::enviar((int) $appointment->cliente_user, $caseState === 'aceptada' ? 'solicitud_aceptada' : 'solicitud_rechazada', $caseNotice, ['id_solicitud' => (int) $linkedCase->id_solicitud]);
                }
            }
            DB::table('citas')->where('id_cita', $id)->update($changes + ['updated_at' => now()]);
            $latest = (object) array_merge((array) $appointment, $changes);
            $this->notifyParticipants($latest, $noticeType, $noticeText);
            return response()->json(['message' => $noticeText, 'estado' => $changes['estado']]);
        });
    }

    public function vincularCaso(Request $request, int $id)
    {
        $appointment = $this->participante($request, $id);
        abort_unless($appointment->estado === 'confirmada', 409, 'Solo puedes habilitar el chat de una cita confirmada.');
        $data = $request->validate([
            'id_solicitud' => ['nullable', 'integer', 'min:1'],
            'id_servicio' => ['nullable', 'integer', 'min:1'],
        ]);
        abort_if(! empty($data['id_solicitud']) && ! empty($data['id_servicio']), 422, 'La solicitud no puede vincular un caso y un servicio al mismo tiempo.');

        return DB::transaction(function () use ($request, $appointment, $id, $data) {
            $locked = DB::table('citas')->where('id_cita', $id)->lockForUpdate()->first();
            abort_unless($locked && $locked->estado === 'confirmada', 409, 'La cita ya no está confirmada.');
            if ($locked->id_solicitud) {
                $case = DB::table('solicitudes as sol')->join('servicios as s', 's.id_servicio', '=', 'sol.id_servicio')
                    ->where('sol.id_solicitud', $locked->id_solicitud)->where('sol.id_cliente', $appointment->id_cliente)->where('s.id_abogado', $appointment->id_abogado)
                    ->select('sol.id_solicitud', 'sol.estado')->lockForUpdate()->first();
                abort_unless($case && in_array($case->estado, ['pendiente', 'aceptada', 'finalizada'], true), 409, 'El caso vinculado ya no puede abrirse desde esta cita.');
                if ($case->estado === 'pendiente') {
                    DB::table('solicitudes')->where('id_solicitud', $case->id_solicitud)->update(['estado' => 'aceptada']);
                    $details = ['id_cita' => $id, 'id_solicitud' => (int) $case->id_solicitud];
                    Avisos::enviar((int) $appointment->cliente_user, 'solicitud_aceptada', 'La cita confirmada habilitó el chat y los pagos del caso.', $details);
                    Avisos::enviar((int) $appointment->abogado_user, 'cita_actualizada', 'La cita confirmada habilitó el chat y los pagos del caso.', $details);
                }
                return response()->json(['message' => 'Chat, llamadas y pagos del caso disponibles.', 'id_solicitud' => (int) $case->id_solicitud]);
            }

            if (! empty($data['id_solicitud'])) {
                $case = DB::table('solicitudes as sol')->join('servicios as s', 's.id_servicio', '=', 'sol.id_servicio')
                    ->where('sol.id_solicitud', $data['id_solicitud'])->where('sol.id_cliente', $appointment->id_cliente)->where('s.id_abogado', $appointment->id_abogado)
                    ->whereIn('sol.estado', ['pendiente', 'aceptada'])->select('sol.id_solicitud', 'sol.estado')->lockForUpdate()->first();
                abort_unless($case, 404, 'El caso no está activo para estos participantes.');
                $caseId = (int) $case->id_solicitud;
                if ($case->estado === 'pendiente') {
                    DB::table('solicitudes')->where('id_solicitud', $caseId)->update(['estado' => 'aceptada']);
                }
            } else {
                $existingCase = DB::table('solicitudes as sol')->join('servicios as s', 's.id_servicio', '=', 'sol.id_servicio')
                    ->where('sol.id_cliente', $appointment->id_cliente)->where('s.id_abogado', $appointment->id_abogado)->whereIn('sol.estado', ['pendiente', 'aceptada'])
                    ->orderByRaw("CASE WHEN sol.estado = 'aceptada' THEN 0 ELSE 1 END")
                    ->select('sol.id_solicitud', 'sol.estado')->lockForUpdate()->first();

                if ($existingCase) {
                    $caseId = (int) $existingCase->id_solicitud;
                    if ($existingCase->estado === 'pendiente') {
                        DB::table('solicitudes')->where('id_solicitud', $caseId)->update(['estado' => 'aceptada']);
                    }
                } else {
                    $serviceQuery = DB::table('servicios')->where('id_abogado', $appointment->id_abogado)->where('estado', 'activo');
                    if (! empty($data['id_servicio'])) $serviceQuery->where('id_servicio', $data['id_servicio']);
                    $service = $serviceQuery->orderBy('id_servicio')->lockForUpdate()->first();
                    abort_unless($service, 409, 'El abogado debe tener al menos un servicio activo para habilitar el chat y los pagos.');
                    $caseId = DB::table('solicitudes')->insertGetId([
                        'id_cliente' => $appointment->id_cliente,
                        'id_servicio' => $service->id_servicio,
                        'mensaje' => 'Consulta aprobada en la cita #'.$id.': '.trim((string) $appointment->motivo),
                        'estado' => 'aceptada',
                    ]);
                }
            }

            DB::table('citas')->where('id_cita', $id)->update(['id_solicitud' => $caseId, 'updated_at' => now()]);
            $notificationDetails = ['id_cita' => $id, 'id_solicitud' => $caseId];
            Avisos::enviar((int) $appointment->cliente_user, 'solicitud_aceptada', 'La cita está vinculada a un caso. Ya puedes abrir el chat y gestionar los pagos.', $notificationDetails);
            Avisos::enviar((int) $appointment->abogado_user, 'cita_actualizada', 'La cita está vinculada a un caso con chat y pagos disponibles.', $notificationDetails);

            return response()->json(['message' => 'Caso vinculado. Ya puedes abrir el chat, las llamadas y los pagos QR.', 'id_solicitud' => $caseId]);
        });
    }

    public function adminIndex(Request $request)
    {
        abort_unless($request->user()->rol === 'administrador', 403);
        $filters = $request->validate([
            'estado' => ['nullable', 'in:pendiente,confirmada,propuesta,rechazada,cancelada,realizada'],
            'q' => ['nullable', 'string', 'max:100'],
            'cliente' => ['nullable', 'string', 'max:100'],
            'abogado' => ['nullable', 'string', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);
        $query = DB::table('citas as c')->leftJoin('clientes as cl', 'cl.id_cliente', '=', 'c.id_cliente')->leftJoin('usuarios as uc', 'uc.id_usuario', '=', 'cl.id_usuario')
            ->leftJoin('abogados as a', 'a.id_abogado', '=', 'c.id_abogado')->leftJoin('usuarios as ua', 'ua.id_usuario', '=', 'a.id_usuario')
            ->select('c.id_cita', 'c.id_solicitud', 'c.estado', 'c.created_at', 'c.updated_at', 'uc.nombre as cliente_nombre', 'uc.apellido as cliente_apellido', 'ua.nombre as abogado_nombre', 'ua.apellido as abogado_apellido', 'a.ciudad');
        if (! empty($filters['estado'])) $query->where('c.estado', $filters['estado']);
        if (! empty($filters['q'])) {
            $term = '%'.trim($filters['q']).'%';
            $query->where(fn ($q) => $q->where('uc.nombre', 'like', $term)->orWhere('uc.apellido', 'like', $term)->orWhere('ua.nombre', 'like', $term)->orWhere('ua.apellido', 'like', $term)->orWhere('c.id_cita', 'like', $term));
        }
        foreach (['cliente' => 'uc', 'abogado' => 'ua'] as $filter => $alias) {
            if (! empty($filters[$filter])) {
                $term = '%'.trim($filters[$filter]).'%';
                $emailAlias = $filter === 'cliente' ? 'uc' : 'ua';
                $query->where(fn ($q) => $q->where("{$alias}.nombre", 'like', $term)->orWhere("{$alias}.apellido", 'like', $term)->orWhere("{$emailAlias}.correo", 'like', $term));
            }
        }
        $estadisticas = DB::table('citas')->select('estado', DB::raw('COUNT(*) AS total'))->groupBy('estado')->pluck('total', 'estado');
        $resumen = ['total' => (int) $estadisticas->sum()];
        foreach (['pendiente', 'confirmada', 'rechazada', 'cancelada', 'realizada'] as $status) $resumen[$status] = (int) ($estadisticas[$status] ?? 0);
        $page = $query->orderByDesc('c.created_at')->paginate((int) ($filters['per_page'] ?? 20));
        $appointmentIds = $page->getCollection()->pluck('id_cita')->all();
        $callFields = ['id_llamada', 'id_cita', 'estado', 'iniciada_at', 'duracion_segundos'];
        if (Schema::hasTable('llamadas') && Schema::hasColumn('llamadas', 'medio')) $callFields[] = 'medio';
        $calls = Schema::hasTable('llamadas') && Schema::hasColumn('llamadas', 'id_cita') && $appointmentIds
            ? DB::table('llamadas')->whereIn('id_cita', $appointmentIds)->orderByDesc('id_llamada')->get($callFields)->groupBy('id_cita') : collect();
        $page->getCollection()->transform(function ($appointment) use ($calls) {
            $appointment->llamadas = ($calls->get($appointment->id_cita) ?? collect())->values();
            return $appointment;
        });
        return response()->json(['citas' => $page, 'estadisticas' => $resumen]);
    }

    public function adminCancelar(Request $request, int $id)
    {
        abort_unless($request->user()->rol === 'administrador', 403);
        $data = $request->validate(['motivo' => ['required', 'string', 'min:5', 'max:1000']]);
        $this->requireTables();
        return DB::transaction(function () use ($request, $id, $data) {
            $appointment = DB::table('citas as c')->join('clientes as cl', 'cl.id_cliente', '=', 'c.id_cliente')->join('abogados as a', 'a.id_abogado', '=', 'c.id_abogado')
                ->where('c.id_cita', $id)->select('c.*', 'cl.id_usuario as cliente_user', 'a.id_usuario as abogado_user')->lockForUpdate()->first();
            abort_unless($appointment && in_array($appointment->estado, ['pendiente', 'confirmada', 'propuesta'], true), 409, 'La cita ya no se puede cancelar.');
            DB::table('citas')->where('id_cita', $id)->update(['estado' => 'cancelada', 'motivo_respuesta' => trim($data['motivo']), 'updated_at' => now()]);
            $this->notifyParticipants($appointment, 'cita_cancelada', 'La administración canceló la cita.');
            $audit = ['id_administrador' => $request->user()->id_usuario, 'tipo_accion' => 'cancelar', 'descripcion' => 'Cancelación administrativa de cita #'.$id.' · Motivo: '.trim($data['motivo'])];
            foreach (['entidad_tipo' => 'cita', 'entidad_id' => $id, 'estado_anterior' => $appointment->estado, 'estado_nuevo' => 'cancelada', 'motivo' => trim($data['motivo'])] as $column => $value) {
                if (Schema::hasColumn('acciones_admin', $column)) $audit[$column] = $value;
            }
            DB::table('acciones_admin')->insert($audit);
            return response()->json(['message' => 'Cita cancelada por administración.']);
        });
    }
}
