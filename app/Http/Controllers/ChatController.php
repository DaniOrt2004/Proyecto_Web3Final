<?php

namespace App\Http\Controllers;

use App\Support\Avisos;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class ChatController extends Controller
{
    private function caso(int $id, int $usuario)
    {
        $caso = DB::table('solicitudes as sol')->join('clientes as c', 'c.id_cliente', '=', 'sol.id_cliente')
            ->join('servicios as s', 's.id_servicio', '=', 'sol.id_servicio')->join('abogados as a', 'a.id_abogado', '=', 's.id_abogado')
            ->where('sol.id_solicitud', $id)->whereIn('sol.estado', ['aceptada', 'finalizada'])
            ->where(function ($query) use ($usuario) { $query->where('c.id_usuario', $usuario)->orWhere('a.id_usuario', $usuario); })
            ->select('sol.id_solicitud', 'sol.estado', 'c.id_usuario as cliente_user', 'a.id_usuario as abogado_user')->first();
        abort_unless($caso, 404, 'Caso no disponible.');
        return $caso;
    }

    public function index(Request $request, int $id)
    {
        $this->caso($id, (int) $request->user()->id_usuario);
        $query = DB::table('mensajes as m')->join('usuarios as u', 'u.id_usuario', '=', 'm.id_remitente')
            ->where('m.id_solicitud', $id)->select('m.id_mensaje', 'm.id_remitente', 'm.contenido', 'm.tipo', 'm.leido_at', 'm.fecha_envio', 'u.nombre', 'u.apellido');
        $unread = (clone $query)->where('m.id_remitente', '<>', $request->user()->id_usuario)->whereNull('m.leido_at')->count();
        if ($request->filled('after')) $query->where('m.id_mensaje', '>', max(0, (int) $request->input('after')));
        $mensajes = $query->orderByDesc('m.id_mensaje')->limit(100)->get()->reverse()->values();
        return response()->json(['mensajes' => $mensajes, 'no_leidos' => $unread]);
    }

    public function enviar(Request $request, int $id)
    {
        $caso = $this->caso($id, (int) $request->user()->id_usuario);
        $data = $request->validate([
            'contenido' => ['nullable', 'string', 'max:5000', 'required_without:imagen'],
            'imagen' => ['nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120', 'required_without:contenido'],
        ]);
        $path = isset($data['imagen']) ? $data['imagen']->store('casos/'.$id.'/mensajes', 'private') : null;
        try {
            $messageId = DB::table('mensajes')->insertGetId([
                'id_solicitud' => $id, 'id_remitente' => $request->user()->id_usuario,
                'contenido' => $data['contenido'] ?? null, 'archivo_path' => $path,
                'tipo' => $path ? 'imagen' : 'texto',
            ]);
        } catch (\Throwable $e) {
            if ($path) Storage::disk('private')->delete($path);
            throw $e;
        }
        $destinatario = (int) $caso->cliente_user === (int) $request->user()->id_usuario ? (int) $caso->abogado_user : (int) $caso->cliente_user;
        Avisos::enviar($destinatario, 'mensaje_nuevo', 'Tienes un mensaje nuevo en un caso.', ['id_solicitud' => $id]);
        return response()->json(['message' => 'Mensaje enviado.', 'id_mensaje' => $messageId], 201);
    }

    public function archivo(Request $request, int $id, int $mensaje)
    {
        $this->caso($id, (int) $request->user()->id_usuario);
        $message = DB::table('mensajes')->where('id_solicitud', $id)->where('id_mensaje', $mensaje)->first();
        abort_unless($message && $message->archivo_path, 404);
        abort_unless(Storage::disk('private')->exists($message->archivo_path), 404);
        return Storage::disk('private')->download($message->archivo_path);
    }

    public function leidos(Request $request, int $id)
    {
        $this->caso($id, (int) $request->user()->id_usuario);
        DB::table('mensajes')->where('id_solicitud', $id)->where('id_remitente', '<>', $request->user()->id_usuario)->whereNull('leido_at')->update(['leido_at' => now()]);
        return response()->json(['message' => 'Mensajes marcados como leídos.']);
    }
}
