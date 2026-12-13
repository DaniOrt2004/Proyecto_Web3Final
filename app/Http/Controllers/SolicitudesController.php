<?php

namespace App\Http\Controllers;

use App\Support\Avisos;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class SolicitudesController extends Controller
{
    public function index(Request $request)
    {
        $filters = $request->validate(['estado' => ['nullable', 'in:pendiente,aceptada,rechazada,finalizada']]);
        $query = DB::table('solicitudes as sol')
            ->join('clientes as c', 'c.id_cliente', '=', 'sol.id_cliente')
            ->join('usuarios as uc', 'uc.id_usuario', '=', 'c.id_usuario')
            ->join('servicios as s', 's.id_servicio', '=', 'sol.id_servicio')
            ->join('abogados as a', 'a.id_abogado', '=', 's.id_abogado')
            ->join('usuarios as ua', 'ua.id_usuario', '=', 'a.id_usuario')
            ->leftJoin('resenas as r', 'r.id_solicitud', '=', 'sol.id_solicitud')
            ->select('sol.*', 's.titulo as servicio', 's.id_abogado', 'c.id_usuario as id_usuario_cliente', 'a.id_usuario as id_usuario_abogado',
                'uc.nombre as cliente_nombre', 'uc.apellido as cliente_apellido', 'ua.nombre as abogado_nombre', 'ua.apellido as abogado_apellido', 'r.id_resena');
        if ($request->user()->rol === 'cliente') $query->where('c.id_usuario', $request->user()->id_usuario);
        elseif ($request->user()->rol === 'abogado') $query->where('a.id_usuario', $request->user()->id_usuario);
        else abort(403);
        if (!empty($filters['estado'])) $query->where('sol.estado', $filters['estado']);
        $solicitudes = $query->orderByDesc('sol.fecha_solicitud')->get()->map(function ($solicitud) {
            $solicitud->cliente = trim($solicitud->cliente_nombre.' '.$solicitud->cliente_apellido);
            $solicitud->abogado = trim($solicitud->abogado_nombre.' '.$solicitud->abogado_apellido);
            unset($solicitud->cliente_nombre, $solicitud->cliente_apellido, $solicitud->abogado_nombre, $solicitud->abogado_apellido);
            return $solicitud;
        });
        return response()->json(['solicitudes' => $solicitudes]);
    }

    public function crear(Request $request)
    {
        abort_unless($request->user()->rol === 'cliente' && $request->user()->estado === 'activo', 403);
        $data = $request->validate(['id_servicio' => ['required', 'integer', 'min:1'], 'mensaje' => ['nullable', 'string', 'max:10000']]);
        $cliente = DB::table('clientes')->where('id_usuario', $request->user()->id_usuario)->first();
        abort_unless($cliente, 403);
        return DB::transaction(function () use ($data, $cliente) {
            DB::table('clientes')->where('id_cliente', $cliente->id_cliente)->lockForUpdate()->first();
            $servicio = DB::table('servicios as s')->join('abogados as a', 'a.id_abogado', '=', 's.id_abogado')->join('usuarios as u', 'u.id_usuario', '=', 'a.id_usuario')
                ->where('s.id_servicio', $data['id_servicio'])->where('s.estado', 'activo')->where('a.estado_aprobacion', 'aprobado')->where('u.estado', 'activo')
                ->select('s.id_servicio', 'a.id_usuario', 'a.id_abogado')->lockForUpdate()->first();
            abort_unless($servicio, 404, 'El servicio no está disponible.');
            $duplicada = DB::table('solicitudes')->join('servicios', 'servicios.id_servicio', '=', 'solicitudes.id_servicio')
                ->where('solicitudes.id_cliente', $cliente->id_cliente)->where('servicios.id_abogado', $servicio->id_abogado)
                ->whereIn('solicitudes.estado', ['pendiente', 'aceptada'])->exists();
            if ($duplicada) return response()->json(['message' => 'Ya tienes una solicitud activa con este abogado.'], 422);
            $id = DB::table('solicitudes')->insertGetId(['id_cliente' => $cliente->id_cliente, 'id_servicio' => $servicio->id_servicio, 'mensaje' => $data['mensaje'] ?? null, 'estado' => 'pendiente']);
            Avisos::enviar((int) $servicio->id_usuario, 'solicitud_nueva', 'Recibiste una nueva solicitud de servicio.', ['id_solicitud' => $id]);
            return response()->json(['message' => 'Solicitud enviada.', 'id_solicitud' => $id], 201);
        });
    }

    public function estado(Request $request, int $id)
    {
        abort_unless($request->user()->rol === 'abogado', 403);
        $data = $request->validate(['estado' => ['required', 'in:aceptada,rechazada,finalizada']]);
        return DB::transaction(function () use ($request, $id, $data) {
            $fields = ['sol.estado', 'c.id_usuario as cliente_user', 'a.estado_aprobacion'];
            if (DB::getSchemaBuilder()->hasColumn('solicitudes', 'monto_acordado')) $fields[] = 'sol.monto_acordado';
            $sol = DB::table('solicitudes as sol')->join('clientes as c', 'c.id_cliente', '=', 'sol.id_cliente')->join('servicios as s', 's.id_servicio', '=', 'sol.id_servicio')->join('abogados as a', 'a.id_abogado', '=', 's.id_abogado')
                ->where('sol.id_solicitud', $id)->where('a.id_usuario', $request->user()->id_usuario)->lockForUpdate()->select($fields)->first();
            abort_unless($sol, 404);
            abort_unless($sol->estado_aprobacion === 'aprobado' && $request->user()->estado === 'activo', 403, 'El perfil debe estar aprobado para gestionar solicitudes.');
            $valid = ($sol->estado === 'pendiente' && in_array($data['estado'], ['aceptada', 'rechazada'], true))
                || ($sol->estado === 'aceptada' && $data['estado'] === 'finalizada');
            abort_unless($valid, 422, 'Transición de estado no permitida.');
            abort_if($sol->estado === 'finalizada', 422, 'El caso finalizado conserva su historial en modo de solo lectura.');
            if ($data['estado'] === 'finalizada' && Schema::hasTable('llamadas')) {
                abort_if(DB::table('llamadas')->where('id_solicitud', $id)->whereIn('estado', ['ringing', 'accepted'])->exists(), 422, 'Finaliza la llamada de voz antes de cerrar el caso.');
            }
            if ($data['estado'] === 'finalizada' && ($sol->monto_acordado ?? null) !== null && DB::getSchemaBuilder()->hasTable('pagos')) {
                $confirmed = (float) DB::table('pagos')->where('id_solicitud', $id)->where('estado', 'confirmado')->sum('monto');
                abort_if(round($confirmed * 100) < round((float) $sol->monto_acordado * 100), 422, 'Confirma todos los pagos antes de finalizar el servicio.');
            }
            DB::table('solicitudes')->where('id_solicitud', $id)->update(['estado' => $data['estado']]);
            $noticeType = match ($data['estado']) {
                'aceptada' => 'solicitud_aceptada',
                'rechazada' => 'solicitud_rechazada',
                default => 'caso_finalizado',
            };
            $noticeText = match ($data['estado']) {
                'aceptada' => 'El abogado aceptó tu solicitud.',
                'rechazada' => 'El abogado rechazó tu solicitud.',
                default => 'El abogado finalizó el servicio.',
            };
            Avisos::enviar((int) $sol->cliente_user, $noticeType, $noticeText, ['id_solicitud' => $id]);
            return response()->json(['message' => 'Estado de la solicitud actualizado.']);
        });
    }
}
