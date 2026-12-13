<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class NotificacionesController extends Controller
{
    public function index(Request $request)
    {
        $userId = $request->user()->id_usuario;
        $query = DB::table('notificaciones')->where('id_usuario', $userId);
        $items = $query->orderByDesc('id_notificacion')->limit(50)->get()->map(function ($notification) use ($request) {
            $data = is_array($notification->datos) ? $notification->datos : (json_decode((string) $notification->datos, true) ?: []);
            $caseId = isset($data['id_solicitud']) ? (int) $data['id_solicitud'] : null;
            $appointmentId = isset($data['id_cita']) ? (int) $data['id_cita'] : null;
            $callId = isset($data['id_llamada']) ? (int) $data['id_llamada'] : null;
            $role = $request->user()->rol;
            $panel = route(match ($role) {
                'administrador' => 'panel.administracion',
                'abogado' => 'panel.abogado',
                default => 'panel.cliente',
            }, [], false);
            $caseUrl = $role === 'administrador' || ! $caseId
                ? $panel.'?tab=solicitudes'
                : $panel.'?caso='.$caseId;
            $appointmentUrl = $panel.'?tab=citas'.($appointmentId ? '&cita='.$appointmentId : '');
            $notification->url = match ($notification->tipo) {
                'cita_solicitada', 'cita_confirmada', 'cita_rechazada', 'cita_propuesta', 'cita_cancelada', 'cita_realizada' => $appointmentUrl,
                'solicitud_nueva' => $panel.'?tab=solicitudes'.($caseId ? '&solicitud='.$caseId : ''),
                'estado_abogado', 'documento_revisado' => $role === 'administrador' ? $panel.'?tab=abogados' : $panel.'?tab=perfil',
                'resena_nueva' => $role === 'administrador'
                    ? $panel.'?tab=resenas'
                    : (isset($data['id_abogado']) ? route('abogados.show', ['id' => (int) $data['id_abogado']], false) : $panel.'?tab=solicitudes'),
                'solicitud_rechazada', 'solicitud_aceptada', 'solicitud_actualizada' => $caseUrl,
                'caso_estado_actualizado' => $panel.'?tab=solicitudes'.($caseId ? '&solicitud='.$caseId : ''),
                'comprobante_recibido', 'pago_confirmado', 'pago_rechazado', 'mensaje_nuevo', 'documento_recibido', 'caso_finalizado', 'servicio_finalizado' => $caseUrl.($callId ? '&llamada='.$callId : ''),
                'llamada_entrante', 'llamada_perdida', 'llamada_rechazada' => $appointmentId
                    ? $appointmentUrl.($callId ? '&llamada='.$callId : '')
                    : $caseUrl.($callId ? '&llamada='.$callId : ''),
                default => $panel.'?tab=avisos',
            };
            $notification->datos = $data;

            return $notification;
        });

        return response()->json([
            'no_leidas' => (clone $query)->whereNull('leido_at')->count(),
            'notificaciones' => $items,
        ]);
    }

    public function leer(Request $request, int $id)
    {
        $updated = DB::table('notificaciones')->where('id_notificacion', $id)->where('id_usuario', $request->user()->id_usuario)
            ->whereNull('leido_at')->update(['leido_at' => now()]);
        abort_unless($updated, 404);
        return response()->json(['message' => 'Notificación marcada como leída.', 'leido_at' => now()->toISOString(), 'no_leidas' => DB::table('notificaciones')->where('id_usuario', $request->user()->id_usuario)->whereNull('leido_at')->count()]);
    }

    public function leerTodas(Request $request)
    {
        DB::table('notificaciones')->where('id_usuario', $request->user()->id_usuario)->whereNull('leido_at')->update(['leido_at' => now()]);
        return response()->json(['message' => 'Notificaciones marcadas como leídas.', 'leido_at' => now()->toISOString(), 'no_leidas' => 0]);
    }
}
