<?php

namespace App\Http\Controllers;

use App\Support\Avisos;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class LlamadasController extends Controller
{
    private const ACTIVAS = ['ringing', 'accepted'];

    /**
     * Restrict audio signaling to Opus when it is present. Some browser SDP
     * parsers reject otherwise valid mappings such as PCMA, DTMF, and comfort
     * noise. Apply this at the signaling boundary for cached frontend bundles too.
     */
    private function normalizarSdpAudio(string $sdp): string
    {
        $sdp = preg_replace("/\\r\\n|\\r|\\n/", "\n", $sdp) ?? $sdp;
        $sections = preg_split('/(?=^m=)/m', $sdp) ?: [$sdp];

        foreach ($sections as &$section) {
            $lines = explode("\n", $section);
            $audioIndex = null;
            foreach ($lines as $index => $line) {
                if (preg_match('/^m=audio\\s/', $line)) { $audioIndex = $index; break; }
            }
            if ($audioIndex === null) continue;

            // Codec fmtp parameters are optional; omit them because strict browser
            // SDP parsers have rejected valid Opus parameters such as minptime.
            $lines = array_values(array_filter($lines, static fn (string $line): bool => ! preg_match('/^a=fmtp:\\d+\\b/i', $line)));

            $opusPayloads = [];
            $optionalPayloads = [];
            foreach ($lines as $line) {
                if (preg_match('/^a=rtpmap:(\\d+)\\s+opus\\/48000(?:\\/|$)/i', $line, $match)) $opusPayloads[] = $match[1];
                elseif (preg_match('/^a=rtpmap:(\\d+)\\s+(?:telephone-event|CN)(?:\\/|$)/i', $line, $match)) $optionalPayloads[] = $match[1];
            }

            $media = preg_split('/\\s+/', trim($lines[$audioIndex])) ?: [];
            $mediaPayloads = array_slice($media, 3);
            $opusMediaPayloads = array_values(array_intersect($mediaPayloads, $opusPayloads));
            if ($opusMediaPayloads) {
                $lines[$audioIndex] = implode(' ', [...array_slice($media, 0, 3), ...$opusMediaPayloads]);
                $keepPayloads = array_fill_keys($opusMediaPayloads, true);
                $lines = array_values(array_filter($lines, static function (string $line) use ($keepPayloads): bool {
                    return ! preg_match('/^a=(?:rtpmap|rtcp-fb):(\\d+)\\b/i', $line, $match) || isset($keepPayloads[$match[1]]);
                }));
                $section = implode("\n", $lines);
                continue;
            }

            if (! $optionalPayloads) continue;
            $voicePayloads = array_values(array_diff($mediaPayloads, $optionalPayloads));
            if (! $voicePayloads) continue;

            $lines[$audioIndex] = implode(' ', [...array_slice($media, 0, 3), ...$voicePayloads]);
            $optionalPayloads = array_fill_keys($optionalPayloads, true);
            $lines = array_values(array_filter($lines, static function (string $line) use ($optionalPayloads): bool {
                return ! preg_match('/^a=(?:rtpmap|rtcp-fb):(\\d+)\\b/i', $line, $match) || ! isset($optionalPayloads[$match[1]]);
            }));
            $section = implode("\n", $lines);
        }
        unset($section);

        return str_replace("\n", "\r\n", implode('', $sections));
    }

    private function requireTables(): void
    {
        abort_unless(Schema::hasTable('llamadas') && Schema::hasTable('senales_llamada'), 503, 'Las llamadas aún no están habilitadas en esta base de datos.');
    }

    private function caso(Request $request, int $id, bool $soloActivo = true)
    {
        $query = DB::table('solicitudes as sol')->join('clientes as c', 'c.id_cliente', '=', 'sol.id_cliente')
            ->join('usuarios as uc', 'uc.id_usuario', '=', 'c.id_usuario')->join('servicios as s', 's.id_servicio', '=', 'sol.id_servicio')
            ->join('abogados as a', 'a.id_abogado', '=', 's.id_abogado')->join('usuarios as ua', 'ua.id_usuario', '=', 'a.id_usuario')
            ->where('sol.id_solicitud', $id)->where(fn ($q) => $q->where('c.id_usuario', $request->user()->id_usuario)->orWhere('a.id_usuario', $request->user()->id_usuario));
        if ($soloActivo) $query->where('sol.estado', 'aceptada')->where('uc.estado', 'activo')->where('ua.estado', 'activo')->where('a.estado_aprobacion', 'aprobado');
        else $query->whereIn('sol.estado', ['aceptada', 'finalizada']);
        $case = $query->select('sol.id_solicitud', 'sol.estado', 'c.id_usuario as cliente_user', 'a.id_usuario as abogado_user')->first();
        abort_unless($case, 404, 'Caso no disponible para llamadas.');
        abort_unless(in_array($request->user()->rol, ['cliente', 'abogado'], true), 403, 'Este rol no puede participar en llamadas.');

        return $case;
    }

    private function cita(Request $request, int $id, bool $soloActiva = true)
    {
        abort_unless(Schema::hasTable('citas'), 503, 'Las citas aún no están habilitadas.');
        $userId = (int) $request->user()->id_usuario;
        $appointment = DB::table('citas as c')->join('clientes as cl', 'cl.id_cliente', '=', 'c.id_cliente')
            ->join('usuarios as uc', 'uc.id_usuario', '=', 'cl.id_usuario')->join('abogados as a', 'a.id_abogado', '=', 'c.id_abogado')
            ->join('usuarios as ua', 'ua.id_usuario', '=', 'a.id_usuario')->where('c.id_cita', $id)
            ->where(fn ($q) => $q->where('cl.id_usuario', $userId)->orWhere('a.id_usuario', $userId))
            ->select('c.id_cita', 'c.estado', 'cl.id_usuario as cliente_user', 'a.id_usuario as abogado_user', 'uc.estado as cliente_estado', 'ua.estado as abogado_estado', 'a.estado_aprobacion')->first();
        abort_unless($appointment, 404, 'Cita no disponible para llamadas.');
        abort_unless(in_array($request->user()->rol, ['cliente', 'abogado'], true), 403);
        abort_unless($appointment->cliente_estado === 'activo' && $appointment->abogado_estado === 'activo' && $appointment->estado_aprobacion === 'aprobado', 403);
        if ($soloActiva) abort_unless($appointment->estado === 'confirmada', 409, 'La cita no está confirmada.');
        else abort_unless(in_array($appointment->estado, ['confirmada', 'realizada', 'cancelada'], true), 409, 'La cita ya no permite esta operación.');
        return $appointment;
    }

    private function relacionLlamada(Request $request, object $call, bool $soloActiva = true): object
    {
        return ! empty($call->id_cita)
            ? $this->cita($request, (int) $call->id_cita, $soloActiva)
            : $this->caso($request, (int) $call->id_solicitud, $soloActiva);
    }

    private function llamada(int $id, int $userId)
    {
        $this->requireTables();
        $call = DB::table('llamadas')->where('id_llamada', $id)
            ->where(fn ($q) => $q->where('id_iniciador', $userId)->orWhere('id_receptor', $userId))->first();
        abort_unless($call, 404, 'Llamada no disponible.');

        return $call;
    }

    private function lockParticipants(int $first, int $second): void
    {
        DB::table('usuarios')->whereIn('id_usuario', [$first, $second])->orderBy('id_usuario')->lockForUpdate()->get();
    }

    private function duration(?string $connectedAt): int
    {
        return $connectedAt ? max(0, now()->timestamp - strtotime($connectedAt)) : 0;
    }

    private function serializarLlamada(?object $call): ?object
    {
        if (! $call) return null;
        $call->medio = $call->medio ?? 'audio';
        foreach (['iniciada_at', 'aceptada_at', 'conectada_at', 'finalizada_at', 'latido_iniciador_at', 'latido_receptor_at'] as $field) {
            if (isset($call->{$field})) $call->{$field} = \Illuminate\Support\Carbon::parse($call->{$field}, config('app.timezone'))->utc()->toIso8601String();
        }

        return $call;
    }

    private function terminar(int $id, string $estado): void
    {
        $call = DB::table('llamadas')->where('id_llamada', $id)->lockForUpdate()->first();
        if (! $call || ! in_array($call->estado, self::ACTIVAS, true)) return;
        $missed = $estado === 'missed';
        DB::table('llamadas')->where('id_llamada', $id)->update([
            'estado' => $estado, 'finalizada_at' => now(), 'duracion_segundos' => $this->duration($call->conectada_at),
        ]);
        DB::table('senales_llamada')->where('id_llamada', $id)->delete();
        if ($missed) {
            $details = ['id_llamada' => $id];
            if ($call->id_solicitud) $details['id_solicitud'] = (int) $call->id_solicitud;
            if ($call->id_cita ?? null) $details['id_cita'] = (int) $call->id_cita;
            $callType = ($call->medio ?? 'audio') === 'video' ? 'videollamada' : 'llamada de voz';
            Avisos::enviar((int) $call->id_iniciador, 'llamada_perdida', 'No respondieron tu '.$callType.'.', $details);
            Avisos::enviar((int) $call->id_receptor, 'llamada_perdida', 'Perdiste una '.$callType.'.', $details);
        }
    }

    private function expirar(int $userId, ?int $caseId = null): void
    {
        $query = DB::table('llamadas')->whereIn('estado', self::ACTIVAS)
            ->where(fn ($q) => $q->where('id_iniciador', $userId)->orWhere('id_receptor', $userId));
        if ($caseId !== null) $query->where('id_solicitud', $caseId);
        foreach ($query->get() as $call) {
            $limit = $call->estado === 'ringing' ? (int) config('webrtc.ring_timeout_seconds', 45) : (int) config('webrtc.heartbeat_timeout_seconds', 45);
            $expired = $call->estado === 'ringing'
                ? now()->timestamp - strtotime($call->iniciada_at) >= $limit
                : (! $call->latido_receptor_at
                    || now()->timestamp - strtotime($call->latido_iniciador_at) >= $limit
                    || now()->timestamp - strtotime($call->latido_receptor_at) >= $limit);
            if (! $expired) continue;
            DB::transaction(function () use ($call) {
                $locked = DB::table('llamadas')->where('id_llamada', $call->id_llamada)->lockForUpdate()->first();
                if (! $locked || ! in_array($locked->estado, self::ACTIVAS, true)) return;
                $limit = $locked->estado === 'ringing' ? (int) config('webrtc.ring_timeout_seconds', 45) : (int) config('webrtc.heartbeat_timeout_seconds', 45);
                $expired = $locked->estado === 'ringing'
                    ? now()->timestamp - strtotime($locked->iniciada_at) >= $limit
                    : (! $locked->latido_receptor_at
                        || now()->timestamp - strtotime($locked->latido_iniciador_at) >= $limit
                        || now()->timestamp - strtotime($locked->latido_receptor_at) >= $limit);
                if ($expired) $this->terminar((int) $locked->id_llamada, $locked->estado === 'ringing' ? 'missed' : 'ended');
            });
        }
    }

    public function iniciar(Request $request, int $id)
    {
        $this->requireTables();
        $medio = $request->validate(['medio' => ['nullable', 'in:audio,video']])['medio'] ?? 'audio';
        abort_if($medio === 'video' && ! Schema::hasColumn('llamadas', 'medio'), 503, 'Las videollamadas requieren la migración local de modalidad de llamada.');
        $case = $this->caso($request, $id);
        $userId = (int) $request->user()->id_usuario;
        $recipient = (int) $case->cliente_user === $userId ? (int) $case->abogado_user : (int) $case->cliente_user;
        $callId = DB::transaction(function () use ($case, $userId, $recipient, $id, $medio) {
            $this->lockParticipants($userId, $recipient);
            $lockedCase = DB::table('solicitudes')->where('id_solicitud', $id)->lockForUpdate()->first();
            abort_unless($lockedCase && $lockedCase->estado === 'aceptada', 409, 'El caso ya no está activo.');
            $this->expirar($userId);
            $this->expirar($recipient);
            $busy = DB::table('llamadas')->whereIn('estado', self::ACTIVAS)
                ->where(fn ($q) => $q->whereIn('id_iniciador', [$userId, $recipient])->orWhereIn('id_receptor', [$userId, $recipient]))->exists();
            abort_if($busy, 409, 'Tú o la otra persona ya participan en una llamada.');
            $row = [
                'id_solicitud' => $id, 'id_iniciador' => $userId, 'id_receptor' => $recipient,
                'estado' => 'ringing', 'iniciada_at' => now(), 'latido_iniciador_at' => now(),
            ];
            if (Schema::hasColumn('llamadas', 'medio')) $row['medio'] = $medio;
            $callId = DB::table('llamadas')->insertGetId($row);
            Avisos::enviar($recipient, 'llamada_entrante', $medio === 'video' ? 'Tienes una videollamada entrante.' : 'Tienes una llamada de voz entrante.', ['id_solicitud' => $id, 'id_llamada' => $callId]);

            return $callId;
        });

        return response()->json(['message' => $medio === 'video' ? 'Videollamada iniciada.' : 'Llamada iniciada.', 'llamada' => $this->serializarLlamada(DB::table('llamadas')->where('id_llamada', $callId)->first())], 201);
    }

    public function historial(Request $request, int $id)
    {
        $this->caso($request, $id, false);
        if (! Schema::hasTable('llamadas') || ! Schema::hasTable('senales_llamada')) return response()->json(['llamadas' => [], 'disponible' => false]);
        $this->expirar((int) $request->user()->id_usuario, $id);
        $fields = [
                'l.id_llamada', 'l.id_solicitud', 'l.id_iniciador', 'l.id_receptor', 'l.estado', 'l.iniciada_at', 'l.aceptada_at', 'l.conectada_at', 'l.finalizada_at', 'l.duracion_segundos',
                'caller.nombre as iniciador_nombre', 'caller.apellido as iniciador_apellido', 'receiver.nombre as receptor_nombre', 'receiver.apellido as receptor_apellido',
            ];
        if (Schema::hasColumn('llamadas', 'medio')) $fields[] = 'l.medio';
        $calls = DB::table('llamadas as l')->join('usuarios as caller', 'caller.id_usuario', '=', 'l.id_iniciador')
            ->join('usuarios as receiver', 'receiver.id_usuario', '=', 'l.id_receptor')->where('l.id_solicitud', $id)
            ->orderByDesc('l.id_llamada')->limit(50)->get($fields)->map(fn ($call) => $this->serializarLlamada($call));

        return response()->json(['llamadas' => $calls, 'disponible' => true]);
    }

    public function iniciarCita(Request $request, int $id)
    {
        $this->requireTables();
        $medio = $request->validate(['medio' => ['nullable', 'in:audio,video']])['medio'] ?? 'audio';
        abort_if($medio === 'video' && ! Schema::hasColumn('llamadas', 'medio'), 503, 'Las videollamadas requieren la migración local de modalidad de llamada.');
        $appointment = $this->cita($request, $id);
        $userId = (int) $request->user()->id_usuario;
        $recipient = (int) $appointment->cliente_user === $userId ? (int) $appointment->abogado_user : (int) $appointment->cliente_user;
        $callId = DB::transaction(function () use ($appointment, $userId, $recipient, $id, $medio) {
            $this->lockParticipants($userId, $recipient);
            $lockedAppointment = DB::table('citas')->where('id_cita', $id)->lockForUpdate()->first();
            abort_unless($lockedAppointment && $lockedAppointment->estado === 'confirmada', 409, 'La cita ya no está confirmada.');
            $this->expirar($userId); $this->expirar($recipient);
            $busy = DB::table('llamadas')->whereIn('estado', self::ACTIVAS)->where(fn ($q) => $q->whereIn('id_iniciador', [$userId, $recipient])->orWhereIn('id_receptor', [$userId, $recipient]))->exists();
            abort_if($busy, 409, 'Tú o la otra persona ya participan en una llamada.');
            $row = ['id_cita' => $id, 'id_iniciador' => $userId, 'id_receptor' => $recipient, 'estado' => 'ringing', 'iniciada_at' => now(), 'latido_iniciador_at' => now()];
            if (Schema::hasColumn('llamadas', 'medio')) $row['medio'] = $medio;
            $callId = DB::table('llamadas')->insertGetId($row);
            Avisos::enviar($recipient, 'llamada_entrante', $medio === 'video' ? 'Tienes una videollamada entrante.' : 'Tienes una llamada de voz entrante.', ['id_cita' => $id, 'id_llamada' => $callId]);
            return $callId;
        });
        return response()->json(['message' => $medio === 'video' ? 'Videollamada iniciada.' : 'Llamada iniciada.', 'llamada' => $this->serializarLlamada(DB::table('llamadas')->where('id_llamada', $callId)->first())], 201);
    }

    public function historialCita(Request $request, int $id)
    {
        $this->cita($request, $id, false);
        if (! Schema::hasTable('llamadas') || ! Schema::hasTable('senales_llamada') || ! Schema::hasColumn('llamadas', 'id_cita')) return response()->json(['llamadas' => [], 'disponible' => false]);
        $this->expirar((int) $request->user()->id_usuario);
        $fields = [
                'l.id_llamada', 'l.id_cita', 'l.id_iniciador', 'l.id_receptor', 'l.estado', 'l.iniciada_at', 'l.aceptada_at', 'l.conectada_at', 'l.finalizada_at', 'l.duracion_segundos',
                'caller.nombre as iniciador_nombre', 'caller.apellido as iniciador_apellido', 'receiver.nombre as receptor_nombre', 'receiver.apellido as receptor_apellido',
            ];
        if (Schema::hasColumn('llamadas', 'medio')) $fields[] = 'l.medio';
        $calls = DB::table('llamadas as l')->join('usuarios as caller', 'caller.id_usuario', '=', 'l.id_iniciador')->join('usuarios as receiver', 'receiver.id_usuario', '=', 'l.id_receptor')
            ->where('l.id_cita', $id)->orderByDesc('l.id_llamada')->limit(50)->get($fields)->map(fn ($call) => $this->serializarLlamada($call));
        return response()->json(['llamadas' => $calls, 'disponible' => true]);
    }

    public function entrantes(Request $request)
    {
        $userId = (int) $request->user()->id_usuario;
        abort_unless(in_array($request->user()->rol, ['cliente', 'abogado'], true), 403);
        if (! Schema::hasTable('llamadas') || ! Schema::hasTable('senales_llamada')) return response()->json(['entrantes' => [], 'disponible' => false]);
        $this->expirar($userId);
        $query = DB::table('llamadas as l')->join('usuarios as u', 'u.id_usuario', '=', 'l.id_iniciador')->where('l.id_receptor', $userId)->where('l.estado', 'ringing');
        if (Schema::hasTable('citas') && Schema::hasColumn('llamadas', 'id_cita')) {
            $query->leftJoin('solicitudes as sol', 'sol.id_solicitud', '=', 'l.id_solicitud')->leftJoin('citas as c', 'c.id_cita', '=', 'l.id_cita')
                ->where(fn ($q) => $q->where(fn ($case) => $case->whereNotNull('l.id_solicitud')->where('sol.estado', 'aceptada'))->orWhere(fn ($appointment) => $appointment->whereNotNull('l.id_cita')->where('c.estado', 'confirmada')));
        } else {
            $query->join('solicitudes as sol', 'sol.id_solicitud', '=', 'l.id_solicitud')->where('sol.estado', 'aceptada');
        }
        $columns = ['l.id_llamada', 'l.id_solicitud', 'l.estado', 'l.iniciada_at', 'u.nombre as iniciador_nombre', 'u.apellido as iniciador_apellido'];
        if (Schema::hasColumn('llamadas', 'medio')) $columns[] = 'l.medio';
        $columns[] = Schema::hasColumn('llamadas', 'id_cita') ? 'l.id_cita' : DB::raw('NULL as id_cita');
        $calls = $query->orderBy('l.id_llamada')->limit(1)->get($columns);

        return response()->json(['entrantes' => $calls]);
    }

    public function aceptar(Request $request, int $id)
    {
        $call = $this->llamada($id, (int) $request->user()->id_usuario);
        $this->relacionLlamada($request, $call);
        abort_unless((int) $call->id_receptor === (int) $request->user()->id_usuario, 403);
        return DB::transaction(function () use ($call, $request, $id) {
            $this->lockParticipants((int) $call->id_iniciador, (int) $call->id_receptor);
            $locked = DB::table('llamadas')->where('id_llamada', $id)->lockForUpdate()->first();
            abort_unless($locked && $locked->estado === 'ringing', 409, 'La llamada ya no está disponible.');
            $active = $locked->id_cita
                ? DB::table('citas')->where('id_cita', $locked->id_cita)->where('estado', 'confirmada')->exists()
                : DB::table('solicitudes')->where('id_solicitud', $locked->id_solicitud)->where('estado', 'aceptada')->exists();
            abort_unless($active, 409, 'El caso o la cita ya no está activo.');
            abort_if(now()->timestamp - strtotime($locked->iniciada_at) >= (int) config('webrtc.ring_timeout_seconds', 45), 409, 'La llamada venció.');
            DB::table('llamadas')->where('id_llamada', $id)->update([
                'estado' => 'accepted', 'aceptada_at' => now(), 'latido_iniciador_at' => now(), 'latido_receptor_at' => now(),
            ]);

            return response()->json(['message' => 'Llamada aceptada.', 'llamada' => $this->serializarLlamada(DB::table('llamadas')->where('id_llamada', $id)->first())]);
        });
    }

    public function rechazar(Request $request, int $id)
    {
        return $this->terminal($request, $id, 'rejected', 'id_receptor', 'llamada_rechazada', 'La otra persona rechazó tu llamada.');
    }

    public function cancelar(Request $request, int $id)
    {
        return $this->terminal($request, $id, 'cancelled', 'id_iniciador');
    }

    public function finalizar(Request $request, int $id)
    {
        return $this->terminal($request, $id, 'ended', null);
    }

    private function terminal(Request $request, int $id, string $status, ?string $actorColumn, ?string $noticeType = null, ?string $noticeText = null)
    {
        $call = $this->llamada($id, (int) $request->user()->id_usuario);
        $this->relacionLlamada($request, $call, false);
        abort_if($actorColumn && (int) $call->{$actorColumn} !== (int) $request->user()->id_usuario, 403);
        return DB::transaction(function () use ($call, $request, $id, $status, $noticeType, $noticeText) {
            $this->lockParticipants((int) $call->id_iniciador, (int) $call->id_receptor);
            $locked = DB::table('llamadas')->where('id_llamada', $id)->lockForUpdate()->first();
            $allowed = $status === 'rejected' || $status === 'cancelled' ? $locked?->estado === 'ringing' : $locked?->estado === 'accepted';
            abort_unless($allowed, 409, 'La llamada ya finalizó o cambió de estado.');
            DB::table('llamadas')->where('id_llamada', $id)->update([
                'estado' => $status, 'finalizada_at' => now(), 'duracion_segundos' => $this->duration($locked->conectada_at),
            ]);
            DB::table('senales_llamada')->where('id_llamada', $id)->delete();
            if ($noticeType) {
                $details = ['id_llamada' => $id];
                if ($locked->id_solicitud) $details['id_solicitud'] = (int) $locked->id_solicitud;
                if ($locked->id_cita ?? null) $details['id_cita'] = (int) $locked->id_cita;
                Avisos::enviar((int) $locked->id_iniciador, $noticeType, $noticeText, $details);
            }

            return response()->json(['message' => match ($status) {'rejected' => 'Llamada rechazada.', 'cancelled' => 'Llamada cancelada.', default => 'Llamada finalizada.'}, 'estado' => $status]);
        });
    }

    public function estado(Request $request, int $id)
    {
        $call = $this->llamada($id, (int) $request->user()->id_usuario);
        $relationship = $this->relacionLlamada($request, $call, false);
        $activeState = $call->id_cita ? $relationship->estado === 'confirmada' : $relationship->estado === 'aceptada';
        if (! $activeState && in_array($call->estado, self::ACTIVAS, true)) {
            DB::transaction(fn () => $this->terminar($id, 'ended'));
        } else {
            $this->expirar((int) $request->user()->id_usuario);
        }
        return response()->json(['llamada' => $this->serializarLlamada(DB::table('llamadas')->where('id_llamada', $id)->first())]);
    }

    public function heartbeat(Request $request, int $id)
    {
        $call = $this->llamada($id, (int) $request->user()->id_usuario);
        $relationship = $this->relacionLlamada($request, $call);
        abort_unless($call->estado === 'accepted' && ($call->id_cita ? $relationship->estado === 'confirmada' : $relationship->estado === 'aceptada'), 409, 'La llamada ya no está activa.');
        $heartbeatColumn = (int) $call->id_iniciador === (int) $request->user()->id_usuario ? 'latido_iniciador_at' : 'latido_receptor_at';
        DB::table('llamadas')->where('id_llamada', $id)->where('estado', 'accepted')->update([$heartbeatColumn => now()]);

        return response()->json(['message' => 'Conexión activa.']);
    }

    public function conectada(Request $request, int $id)
    {
        $call = $this->llamada($id, (int) $request->user()->id_usuario);
        $this->relacionLlamada($request, $call);
        abort_unless($call->estado === 'accepted', 409, 'La llamada ya no está conectando.');
        return DB::transaction(function () use ($id) {
            $locked = DB::table('llamadas')->where('id_llamada', $id)->lockForUpdate()->first();
            abort_unless($locked && $locked->estado === 'accepted' && $locked->respuesta_enviada_at, 409, 'La llamada aún no recibió la respuesta de audio.');
            if (! $locked->conectada_at) DB::table('llamadas')->where('id_llamada', $id)->update(['conectada_at' => now()]);
            return response()->json(['llamada' => $this->serializarLlamada(DB::table('llamadas')->where('id_llamada', $id)->first())]);
        });
    }

    public function configurarIce(Request $request, int $id)
    {
        $call = $this->llamada($id, (int) $request->user()->id_usuario);
        $this->relacionLlamada($request, $call);
        abort_unless(in_array($call->estado, self::ACTIVAS, true), 409, 'La llamada ya no está activa.');
        abort_if($call->estado === 'ringing' && (int) $call->id_iniciador !== (int) $request->user()->id_usuario, 409, 'Acepta la llamada antes de preparar el audio.');
        $iceServers = [];
        foreach (config('webrtc.stun_urls', []) as $url) $iceServers[] = ['urls' => $url];
        $turnUrls = config('webrtc.turn_urls', []);
        $secret = config('webrtc.turn_shared_secret');
        if ($turnUrls && is_string($secret) && $secret !== '') {
            $username = (string) (now()->timestamp + max(300, (int) config('webrtc.turn_credential_ttl', 3600))).':lc-'.(int) $request->user()->id_usuario;
            $credential = base64_encode(hash_hmac('sha1', $username, $secret, true));
            $iceServers[] = ['urls' => $turnUrls, 'username' => $username, 'credential' => $credential, 'credentialType' => 'password'];
        }

        return response()->json(['iceServers' => $iceServers, 'turnAvailable' => count($iceServers) > count(config('webrtc.stun_urls', []))]);
    }

    public function enviarSenal(Request $request, int $id)
    {
        $call = $this->llamada($id, (int) $request->user()->id_usuario);
        $this->relacionLlamada($request, $call);
        abort_unless(in_array($call->estado, self::ACTIVAS, true), 409, 'La llamada ya no acepta señalización.');
        $data = $request->validate([
            'tipo' => ['required', 'in:offer,answer,ice-candidate'],
            'contenido' => ['required', 'array'],
            'contenido.type' => ['required_if:tipo,offer,answer', 'in:offer,answer'],
            'contenido.sdp' => ['required_if:tipo,offer,answer', 'string', 'max:60000'],
            'contenido.candidate' => ['required_if:tipo,ice-candidate', 'string', 'max:4096'],
            'contenido.sdpMid' => ['nullable', 'string', 'max:256'],
            'contenido.sdpMLineIndex' => ['nullable', 'integer', 'min:0', 'max:999'],
            'contenido.usernameFragment' => ['nullable', 'string', 'max:256'],
        ]);
        $userId = (int) $request->user()->id_usuario;
        if ($data['tipo'] === 'offer') abort_unless($userId === (int) $call->id_iniciador, 403, 'Solo quien inicia puede enviar la oferta inicial.');
        if ($data['tipo'] === 'answer') abort_unless($userId === (int) $call->id_receptor && $call->estado === 'accepted', 403, 'Solo la persona que acepta puede responder la oferta.');
        $recipient = $userId === (int) $call->id_iniciador ? (int) $call->id_receptor : (int) $call->id_iniciador;
        $safeContent = match ($data['tipo']) {
            'offer', 'answer' => ['type' => $data['contenido']['type'], 'sdp' => $this->normalizarSdpAudio($data['contenido']['sdp'])],
            default => array_intersect_key($data['contenido'], array_flip(['candidate', 'sdpMid', 'sdpMLineIndex', 'usernameFragment'])),
        };
        $signalId = DB::transaction(function () use ($id, $userId, $recipient, $data, $safeContent) {
            $locked = DB::table('llamadas')->where('id_llamada', $id)->lockForUpdate()->first();
            abort_unless($locked && in_array($locked->estado, self::ACTIVAS, true), 409, 'La llamada ya no acepta señalización.');
            $active = $locked->id_cita
                ? DB::table('citas')->where('id_cita', $locked->id_cita)->where('estado', 'confirmada')->exists()
                : DB::table('solicitudes')->where('id_solicitud', $locked->id_solicitud)->where('estado', 'aceptada')->exists();
            abort_unless($active, 409, 'El caso o la cita ya no está activo.');
            if ($data['tipo'] === 'offer') {
                abort_unless(! $locked->oferta_enviada_at, 409, 'La oferta de audio ya fue enviada.');
                DB::table('llamadas')->where('id_llamada', $id)->update(['oferta_enviada_at' => now()]);
            }
            if ($data['tipo'] === 'answer') {
                abort_unless($locked->oferta_enviada_at && ! $locked->respuesta_enviada_at, 409, 'La oferta no está disponible o ya fue respondida.');
                DB::table('llamadas')->where('id_llamada', $id)->update(['respuesta_enviada_at' => now()]);
            }
            if ($data['tipo'] === 'ice-candidate') {
                abort_if($locked->estado === 'ringing' && $userId !== (int) $locked->id_iniciador, 409, 'Acepta la llamada antes de enviar candidatos de audio.');
            }
            return DB::table('senales_llamada')->insertGetId([
                'id_llamada' => $id, 'id_emisor' => $userId, 'id_receptor' => $recipient,
                'tipo' => $data['tipo'], 'contenido' => json_encode($safeContent, JSON_UNESCAPED_UNICODE), 'creada_at' => now(),
            ]);
        });
        DB::table('senales_llamada')->where('creada_at', '<', now()->subMinutes((int) config('webrtc.signal_ttl_minutes', 10)))->delete();
        return response()->json(['message' => 'Señal enviada.', 'id_senal' => $signalId], 201);
    }

    public function senales(Request $request, int $id)
    {
        $call = $this->llamada($id, (int) $request->user()->id_usuario);
        $this->relacionLlamada($request, $call);
        $data = $request->validate(['after' => ['nullable', 'integer', 'min:0']]);
        DB::table('senales_llamada')->where('creada_at', '<', now()->subMinutes((int) config('webrtc.signal_ttl_minutes', 10)))->delete();
        $events = DB::table('senales_llamada')->where('id_llamada', $id)->where('id_receptor', $request->user()->id_usuario)
            ->where('id_senal', '>', (int) ($data['after'] ?? 0))->orderBy('id_senal')->limit(100)->get();
        foreach ($events as $event) $event->contenido = json_decode((string) $event->contenido, true);

        return response()->json(['estado' => DB::table('llamadas')->where('id_llamada', $id)->value('estado'), 'senales' => $events]);
    }

    public function confirmarSenales(Request $request, int $id)
    {
        $call = $this->llamada($id, (int) $request->user()->id_usuario);
        $this->relacionLlamada($request, $call);
        $data = $request->validate(['ids' => ['required', 'array', 'max:100'], 'ids.*' => ['required', 'integer', 'min:1']]);
        if ($data['ids']) DB::table('senales_llamada')->where('id_llamada', $id)->where('id_receptor', $request->user()->id_usuario)->whereIn('id_senal', $data['ids'])->delete();
        return response()->json(['message' => 'Señales recibidas.']);
    }
}
