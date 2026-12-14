<?php

namespace App\Http\Controllers;

use App\Support\Avisos;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class CitasController extends Controller
{
    private const DURACION_DEFAULT = 60;
    private const RESERVAN = ['pendiente', 'confirmada', 'propuesta'];

    private function requireTables(): void
    {
        abort_unless(Schema::hasTable('citas') && Schema::hasTable('disponibilidad_abogado'), 503, 'La agenda todavía no está habilitada.');
    }

    private function zona(): string
    {
        return 'America/La_Paz';
    }

    private function abogado(int $id, bool $soloAprobado = true): object
    {
        $query = DB::table('abogados as a')->join('usuarios as u', 'u.id_usuario', '=', 'a.id_usuario')->where('a.id_abogado', $id);
        if ($soloAprobado) $query->where('a.estado_aprobacion', 'aprobado')->where('u.estado', 'activo');
        $lawyer = $query->select('a.*', 'u.id_usuario', 'u.nombre', 'u.apellido', 'u.estado as estado_usuario')->first();
        abort_unless($lawyer, 404, 'Abogado no disponible.');
        return $lawyer;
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

    private function horario(string $fecha, string $hora, int $duracion): array
    {
        abort_unless($duracion >= 15 && $duracion <= 240 && $duracion % 15 === 0, 422, 'La duración debe ser un múltiplo de 15 minutos entre 15 y 240.');
        try {
            $inicio = CarbonImmutable::createFromFormat('!Y-m-d H:i', "$fecha $hora", $this->zona());
        } catch (\Throwable) {
            throw ValidationException::withMessages(['hora' => 'Indica una fecha y hora válidas.']);
        }
        abort_if($inicio->lessThanOrEqualTo(now($this->zona())), 422, 'La cita debe comenzar en el futuro.');
        return [$inicio, $inicio->addMinutes($duracion)];
    }

    private function tieneDisponibilidad(int $lawyerId, CarbonImmutable $inicio, CarbonImmutable $fin): bool
    {
        $ranges = DB::table('disponibilidad_abogado')->where('id_abogado', $lawyerId)->where('dia_semana', $inicio->dayOfWeekIso)->where('activo', true)->get();
        foreach ($ranges as $range) {
            $duration = (int) ($range->duracion_minutos ?? self::DURACION_DEFAULT);
            $rangeStart = CarbonImmutable::parse($inicio->format('Y-m-d').' '.$range->hora_inicio, $this->zona());
            $offset = (int) $rangeStart->diffInMinutes($inicio);
            if ($duration === (int) $inicio->diffInMinutes($fin) && $inicio->greaterThanOrEqualTo($rangeStart)
                && $fin->format('H:i:s') <= $range->hora_fin && $offset % $duration === 0) return true;
        }
        return false;
    }

    private function colisiona(int $lawyerId, CarbonImmutable $inicio, CarbonImmutable $fin, ?int $except = null): bool
    {
        $query = DB::table('citas')->where('id_abogado', $lawyerId)->whereIn('estado', self::RESERVAN)
            ->where(function ($q) use ($inicio, $fin) {
                $q->where(fn ($slot) => $slot->where('fecha_hora_inicio', '<', $fin)->where('fecha_hora_fin', '>', $inicio))
                    ->orWhere(fn ($slot) => $slot->whereNotNull('fecha_propuesta_inicio')->where('fecha_propuesta_inicio', '<', $fin)->where('fecha_propuesta_fin', '>', $inicio));
            });
        if ($except) $query->where('id_cita', '<>', $except);
        return $query->exists();
    }

    private function colisionaCliente(int $clientId, CarbonImmutable $inicio, CarbonImmutable $fin, ?int $except = null): bool
    {
        $query = DB::table('citas')->where('id_cliente', $clientId)->whereIn('estado', self::RESERVAN)
            ->where(function ($q) use ($inicio, $fin) {
                $q->where(fn ($slot) => $slot->where('fecha_hora_inicio', '<', $fin)->where('fecha_hora_fin', '>', $inicio))
                    ->orWhere(fn ($slot) => $slot->whereNotNull('fecha_propuesta_inicio')->where('fecha_propuesta_inicio', '<', $fin)->where('fecha_propuesta_fin', '>', $inicio));
            });
        if ($except) $query->where('id_cita', '<>', $except);
        return $query->exists();
    }

    private function horariosDisponibles(int $lawyerId, string $fecha): array
    {
        $day = CarbonImmutable::createFromFormat('!Y-m-d', $fecha, $this->zona());
        $ranges = DB::table('disponibilidad_abogado')->where('id_abogado', $lawyerId)->where('dia_semana', $day->dayOfWeekIso)->where('activo', true)->orderBy('hora_inicio')->get();
        $slots = [];
        foreach ($ranges as $range) {
            $duration = (int) ($range->duracion_minutos ?? self::DURACION_DEFAULT);
            $start = CarbonImmutable::parse($fecha.' '.$range->hora_inicio, $this->zona());
            $end = CarbonImmutable::parse($fecha.' '.$range->hora_fin, $this->zona());
            while ($start->addMinutes($duration)->lessThanOrEqualTo($end)) {
                $slotEnd = $start->addMinutes($duration);
                if ($start->greaterThan(now($this->zona())) && ! $this->colisiona($lawyerId, $start, $slotEnd)) {
                    $slots[] = ['hora' => $start->format('H:i'), 'fin' => $slotEnd->format('H:i'), 'duracion_minutos' => $duration, 'zona' => 'Bolivia (UTC−4)'];
                }
                $start = $slotEnd;
            }
        }
        return $slots;
    }

    private function notifyParticipants(object $appointment, string $type, string $message): void
    {
        $details = ['id_cita' => (int) $appointment->id_cita];
        if ($appointment->id_solicitud) $details['id_solicitud'] = (int) $appointment->id_solicitud;
        Avisos::enviar((int) $appointment->cliente_user, $type, $message, $details);
        Avisos::enviar((int) $appointment->abogado_user, $type, $message, $details);
    }

    public function disponibilidadPublica(Request $request, int $id)
    {
        $this->requireTables();
        $data = $request->validate(['fecha' => ['required', 'date_format:Y-m-d', 'after_or_equal:today']]);
        $lawyer = $this->abogado($id);
        return response()->json(['abogado' => ['id_abogado' => $lawyer->id_abogado, 'nombre' => $lawyer->nombre.' '.$lawyer->apellido], 'fecha' => $data['fecha'], 'zona_horaria' => $this->zona(), 'horarios' => $this->horariosDisponibles($id, $data['fecha'])]);
    }

    public function disponibilidadPropia(Request $request)
    {
        $this->requireTables();
        abort_unless($request->user()->rol === 'abogado', 403);
        $lawyer = DB::table('abogados')->where('id_usuario', $request->user()->id_usuario)->first();
        abort_unless($lawyer, 404);
        return response()->json(['zona_horaria' => $this->zona(), 'disponibilidad' => DB::table('disponibilidad_abogado')->where('id_abogado', $lawyer->id_abogado)->orderBy('dia_semana')->orderBy('hora_inicio')->get()]);
    }

    public function guardarDisponibilidad(Request $request)
    {
        $this->requireTables();
        abort_unless($request->user()->rol === 'abogado', 403);
        $data = $request->validate([
            'disponibilidad' => ['required', 'array', 'max:56'],
            'disponibilidad.*.dia_semana' => ['required', 'integer', 'between:1,7'],
            'disponibilidad.*.hora_inicio' => ['required', 'date_format:H:i'],
            'disponibilidad.*.hora_fin' => ['required', 'date_format:H:i'],
            'disponibilidad.*.duracion_minutos' => ['nullable', 'integer', 'between:15,240'],
        ]);
        $lawyer = DB::table('abogados')->where('id_usuario', $request->user()->id_usuario)->first();
        abort_unless($lawyer, 404);
        $windows = [];
        foreach ($data['disponibilidad'] as $item) {
            abort_unless($item['hora_inicio'] < $item['hora_fin'], 422, 'La hora de fin debe ser posterior a la hora de inicio.');
            $duration = (int) ($item['duracion_minutos'] ?? self::DURACION_DEFAULT);
            abort_unless($duration % 15 === 0, 422, 'La duración debe ser múltiplo de 15 minutos.');
            $key = (int) $item['dia_semana'];
            foreach ($windows[$key] ?? [] as [$from, $to]) abort_if($item['hora_inicio'] < $to && $item['hora_fin'] > $from, 422, 'Los horarios de disponibilidad no pueden superponerse.');
            $windows[$key][] = [$item['hora_inicio'], $item['hora_fin']];
        }
        DB::transaction(function () use ($lawyer, $data) {
            DB::table('abogados')->where('id_abogado', $lawyer->id_abogado)->lockForUpdate()->first();
            DB::table('disponibilidad_abogado')->where('id_abogado', $lawyer->id_abogado)->delete();
            foreach ($data['disponibilidad'] as $item) DB::table('disponibilidad_abogado')->insert([
                'id_abogado' => $lawyer->id_abogado, 'dia_semana' => $item['dia_semana'], 'hora_inicio' => $item['hora_inicio'], 'hora_fin' => $item['hora_fin'], 'duracion_minutos' => $item['duracion_minutos'] ?? self::DURACION_DEFAULT, 'activo' => true,
            ]);
        });
        return response()->json(['message' => 'Disponibilidad guardada.', 'zona_horaria' => $this->zona()]);
    }

    public function solicitar(Request $request, int $id)
    {
        $this->requireTables();
        abort_unless($request->user()->rol === 'cliente', 403);
        $data = $request->validate(['fecha' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'], 'hora' => ['required', 'date_format:H:i'], 'duracion_minutos' => ['nullable', 'integer', 'between:15,240'], 'motivo' => ['required', 'string', 'min:5', 'max:3000'], 'id_solicitud' => ['nullable', 'integer']]);
        $duration = (int) ($data['duracion_minutos'] ?? self::DURACION_DEFAULT);
        [$start, $end] = $this->horario($data['fecha'], $data['hora'], $duration);
        $client = DB::table('clientes')->where('id_usuario', $request->user()->id_usuario)->first();
        abort_unless($client, 403);
        return DB::transaction(function () use ($request, $id, $data, $start, $end, $client) {
            DB::table('clientes')->where('id_cliente', $client->id_cliente)->lockForUpdate()->first();
            $lawyer = DB::table('abogados as a')->join('usuarios as u', 'u.id_usuario', '=', 'a.id_usuario')->where('a.id_abogado', $id)->where('a.estado_aprobacion', 'aprobado')->where('u.estado', 'activo')->select('a.*', 'u.id_usuario')->lockForUpdate()->first();
            abort_unless($lawyer, 404, 'Abogado no disponible.');
            abort_unless($this->tieneDisponibilidad($id, $start, $end), 422, 'Ese horario no está disponible para el abogado.');
            abort_if($this->colisiona($id, $start, $end), 409, 'Ese horario acaba de ser reservado. Elige otro.');
            abort_if($this->colisionaCliente((int) $client->id_cliente, $start, $end), 409, 'Ya tienes otra cita en ese horario.');
            if (! empty($data['id_solicitud'])) abort_unless(DB::table('solicitudes as sol')->join('servicios as s', 's.id_servicio', '=', 'sol.id_servicio')->where('sol.id_solicitud', $data['id_solicitud'])->where('sol.id_cliente', $client->id_cliente)->where('s.id_abogado', $id)->whereIn('sol.estado', ['aceptada', 'finalizada'])->exists(), 422, 'La cita solo puede vincularse a un caso tuyo con este abogado.');
            $appointmentId = DB::table('citas')->insertGetId([
                'id_cliente' => $client->id_cliente, 'id_abogado' => $id, 'id_solicitud' => $data['id_solicitud'] ?? null,
                'fecha_hora_inicio' => $start->format('Y-m-d H:i:s'), 'fecha_hora_fin' => $end->format('Y-m-d H:i:s'),
                'motivo' => trim($data['motivo']), 'estado' => 'pendiente',
            ]);
            Avisos::enviar((int) $lawyer->id_usuario, 'cita_solicitada', 'Tienes una nueva solicitud de cita.', ['id_cita' => $appointmentId]);
            return response()->json(['message' => 'Solicitud de cita enviada.', 'id_cita' => $appointmentId, 'estado' => 'pendiente', 'zona_horaria' => $this->zona()], 201);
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
            ->orderBy('c.fecha_hora_inicio')->get(['c.*', 'cl.id_usuario as cliente_user', 'a.id_usuario as abogado_user', 'uc.nombre as cliente_nombre', 'uc.apellido as cliente_apellido', 'ua.nombre as abogado_nombre', 'ua.apellido as abogado_apellido', 'a.ciudad']);
        $ids = $appointments->pluck('id_cita')->all();
        $calls = Schema::hasTable('llamadas') && Schema::hasColumn('llamadas', 'id_cita') && $ids ? DB::table('llamadas')->whereIn('id_cita', $ids)->orderByDesc('id_llamada')->get()->groupBy('id_cita') : collect();
        $appointments = $appointments->map(function ($item) use ($calls, $request) {
            $isClient = (int) $item->cliente_user === (int) $request->user()->id_usuario;
            $item->contacto = $isClient ? $item->abogado_nombre.' '.$item->abogado_apellido : $item->cliente_nombre.' '.$item->cliente_apellido;
            $item->fecha_hora_inicio = CarbonImmutable::parse($item->fecha_hora_inicio, $this->zona())->format('Y-m-d H:i:s');
            $item->fecha_hora_fin = CarbonImmutable::parse($item->fecha_hora_fin, $this->zona())->format('Y-m-d H:i:s');
            if ($item->fecha_propuesta_inicio) $item->fecha_propuesta_inicio = CarbonImmutable::parse($item->fecha_propuesta_inicio, $this->zona())->format('Y-m-d H:i:s');
            if ($item->fecha_propuesta_fin) $item->fecha_propuesta_fin = CarbonImmutable::parse($item->fecha_propuesta_fin, $this->zona())->format('Y-m-d H:i:s');
            $item->llamadas = ($calls->get($item->id_cita) ?? collect())->map(fn ($call) => [
                'id_llamada' => $call->id_llamada, 'estado' => $call->estado, 'iniciada_at' => $call->iniciada_at,
                'duracion_segundos' => $call->duracion_segundos,
            ])->values();
            unset($item->cliente_user, $item->abogado_user, $item->cliente_nombre, $item->cliente_apellido, $item->abogado_nombre, $item->abogado_apellido);
            return $item;
        });
        return response()->json(['citas' => $appointments, 'zona_horaria' => $this->zona()]);
    }

    public function actualizar(Request $request, int $id)
    {
        $appointment = $this->participante($request, $id);
        $data = $request->validate([
            'accion' => ['required', 'string', 'in:confirmar,rechazar,proponer,aceptar_propuesta,rechazar_propuesta,cancelar,realizada'],
            'fecha' => ['required_if:accion,proponer', 'nullable', 'date_format:Y-m-d', 'after_or_equal:today'],
            'hora' => ['required_if:accion,proponer', 'nullable', 'date_format:H:i'],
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
            $changes = ['estado' => 'confirmada', 'motivo_respuesta' => $data['motivo'] ?? null]; $noticeType = 'cita_confirmada'; $noticeText = 'El abogado confirmó tu cita.';
        } elseif ($action === 'rechazar') {
            abort_unless($isLawyer && $appointment->estado === 'pendiente', 409);
            abort_unless(trim($data['motivo'] ?? '') !== '', 422, 'Indica el motivo del rechazo.');
            $changes = ['estado' => 'rechazada', 'motivo_respuesta' => trim($data['motivo'])]; $noticeType = 'cita_rechazada'; $noticeText = 'El abogado rechazó tu cita.';
        } elseif ($action === 'proponer') {
            abort_unless($isLawyer && in_array($appointment->estado, ['pendiente', 'confirmada'], true), 409);
            $duration = (int) CarbonImmutable::parse($appointment->fecha_hora_inicio, $this->zona())->diffInMinutes(CarbonImmutable::parse($appointment->fecha_hora_fin, $this->zona()));
            [$start, $end] = $this->horario($data['fecha'], $data['hora'], $duration);
            abort_unless($this->tieneDisponibilidad((int) $appointment->id_abogado, $start, $end), 422, 'La nueva hora no está en tu disponibilidad.');
            abort_if($this->colisiona((int) $appointment->id_abogado, $start, $end, $id), 409, 'La nueva hora ya está reservada.');
            $changes = ['estado' => 'propuesta', 'fecha_propuesta_inicio' => $start->format('Y-m-d H:i:s'), 'fecha_propuesta_fin' => $end->format('Y-m-d H:i:s'), 'motivo_respuesta' => $data['motivo'] ?? null];
            $noticeType = 'cita_propuesta'; $noticeText = 'El abogado propuso otra fecha y hora para tu cita.';
        } elseif ($action === 'aceptar_propuesta') {
            abort_unless(! $isLawyer && $appointment->estado === 'propuesta' && $appointment->fecha_propuesta_inicio, 409);
            $changes = ['estado' => 'confirmada', 'fecha_hora_inicio' => $appointment->fecha_propuesta_inicio, 'fecha_hora_fin' => $appointment->fecha_propuesta_fin, 'fecha_propuesta_inicio' => null, 'fecha_propuesta_fin' => null];
            $noticeType = 'cita_confirmada'; $noticeText = 'El cliente aceptó la nueva fecha de la cita.';
        } elseif ($action === 'rechazar_propuesta') {
            abort_unless(! $isLawyer && $appointment->estado === 'propuesta', 409);
            $changes = ['estado' => 'cancelada', 'fecha_propuesta_inicio' => null, 'fecha_propuesta_fin' => null]; $noticeType = 'cita_cancelada'; $noticeText = 'El cliente no aceptó la nueva fecha y canceló la cita.';
        } elseif ($action === 'cancelar') {
            abort_unless(in_array($appointment->estado, ['pendiente', 'confirmada', 'propuesta'], true), 409);
            $cancelDate = $appointment->estado === 'propuesta' && $appointment->fecha_propuesta_inicio
                ? $appointment->fecha_propuesta_inicio : $appointment->fecha_hora_inicio;
            abort_if(CarbonImmutable::parse($cancelDate, $this->zona())->lessThanOrEqualTo(now($this->zona())), 422, 'Solo puedes cancelar citas futuras.');
            if ($isLawyer) abort_unless(trim($data['motivo'] ?? '') !== '', 422, 'Indica el motivo de la cancelación.');
            $changes = ['estado' => 'cancelada', 'motivo_respuesta' => trim($data['motivo'] ?? '') ?: ($isLawyer ? 'Cancelada por el abogado' : 'Cancelada por el cliente'), 'fecha_propuesta_inicio' => null, 'fecha_propuesta_fin' => null];
            $noticeType = 'cita_cancelada'; $noticeText = $isLawyer ? 'El abogado canceló la cita.' : 'El cliente canceló la cita.';
        } else {
            abort_unless($isLawyer && $appointment->estado === 'confirmada', 409);
            abort_if(CarbonImmutable::parse($appointment->fecha_hora_inicio, $this->zona())->greaterThan(now($this->zona())), 422, 'La cita solo puede marcarse realizada cuando ya haya comenzado.');
            $changes = ['estado' => 'realizada']; $noticeType = 'cita_realizada'; $noticeText = 'La cita se marcó como realizada.';
        }
        return DB::transaction(function () use ($request, $appointment, $id, $changes, $noticeType, $noticeText) {
            DB::table('clientes')->where('id_cliente', $appointment->id_cliente)->lockForUpdate()->first();
            DB::table('abogados')->where('id_abogado', $appointment->id_abogado)->lockForUpdate()->first();
            $locked = DB::table('citas')->where('id_cita', $id)->lockForUpdate()->first();
            abort_unless($locked && $locked->estado === $appointment->estado, 409, 'La cita cambió; actualiza la agenda.');
            if (! empty($changes['fecha_propuesta_inicio'])) {
                $proposalStart = CarbonImmutable::parse($changes['fecha_propuesta_inicio'], $this->zona());
                $proposalEnd = CarbonImmutable::parse($changes['fecha_propuesta_fin'], $this->zona());
                abort_unless($this->tieneDisponibilidad((int) $appointment->id_abogado, $proposalStart, $proposalEnd), 422, 'La nueva hora ya no está en tu disponibilidad.');
                abort_if($this->colisiona((int) $appointment->id_abogado, $proposalStart, $proposalEnd, $id), 409, 'La nueva hora acaba de ser reservada.');
                abort_if($this->colisionaCliente((int) $appointment->id_cliente, $proposalStart, $proposalEnd, $id), 409, 'El cliente ya tiene otra cita en ese horario.');
            }
            if (($changes['estado'] ?? null) === 'confirmada' && isset($changes['fecha_hora_inicio'])) {
                $proposalStart = CarbonImmutable::parse($changes['fecha_hora_inicio'], $this->zona());
                $proposalEnd = CarbonImmutable::parse($changes['fecha_hora_fin'], $this->zona());
                abort_if($this->colisiona((int) $appointment->id_abogado, $proposalStart, $proposalEnd, $id), 409, 'Ese horario fue reservado por otra persona; solicita una nueva fecha.');
                abort_if($this->colisionaCliente((int) $appointment->id_cliente, $proposalStart, $proposalEnd, $id), 409, 'Ya tienes otra cita en ese horario.');
            }
            DB::table('citas')->where('id_cita', $id)->update($changes + ['updated_at' => now()]);
            $latest = (object) array_merge((array) $appointment, $changes);
            $this->notifyParticipants($latest, $noticeType, $noticeText);
            return response()->json(['message' => $noticeText, 'estado' => $changes['estado']]);
        });
    }

    public function adminIndex(Request $request)
    {
        abort_unless($request->user()->rol === 'administrador', 403);
        $filters = $request->validate([
            'estado' => ['nullable', 'in:pendiente,confirmada,propuesta,rechazada,cancelada,realizada'],
            'desde' => ['nullable', 'date_format:Y-m-d'],
            'hasta' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:desde'],
            'q' => ['nullable', 'string', 'max:100'],
            'cliente' => ['nullable', 'string', 'max:100'],
            'abogado' => ['nullable', 'string', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);
        $query = DB::table('citas as c')->leftJoin('clientes as cl', 'cl.id_cliente', '=', 'c.id_cliente')->leftJoin('usuarios as uc', 'uc.id_usuario', '=', 'cl.id_usuario')
            ->leftJoin('abogados as a', 'a.id_abogado', '=', 'c.id_abogado')->leftJoin('usuarios as ua', 'ua.id_usuario', '=', 'a.id_usuario')
            ->select('c.id_cita', 'c.id_solicitud', 'c.fecha_hora_inicio', 'c.fecha_hora_fin', 'c.fecha_propuesta_inicio', 'c.fecha_propuesta_fin', 'c.estado', 'c.created_at', 'c.updated_at', 'uc.nombre as cliente_nombre', 'uc.apellido as cliente_apellido', 'ua.nombre as abogado_nombre', 'ua.apellido as abogado_apellido', 'a.ciudad');
        if (! empty($filters['estado'])) $query->where('c.estado', $filters['estado']);
        if (! empty($filters['desde'])) $query->whereDate('c.fecha_hora_inicio', '>=', $filters['desde']);
        if (! empty($filters['hasta'])) $query->whereDate('c.fecha_hora_inicio', '<=', $filters['hasta']);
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
        foreach (['pendiente', 'confirmada', 'propuesta', 'rechazada', 'cancelada', 'realizada'] as $status) $resumen[$status] = (int) ($estadisticas[$status] ?? 0);
        $page = $query->orderByDesc('c.fecha_hora_inicio')->paginate((int) ($filters['per_page'] ?? 20));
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
            DB::table('citas')->where('id_cita', $id)->update(['estado' => 'cancelada', 'motivo_respuesta' => trim($data['motivo']), 'fecha_propuesta_inicio' => null, 'fecha_propuesta_fin' => null, 'updated_at' => now()]);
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
