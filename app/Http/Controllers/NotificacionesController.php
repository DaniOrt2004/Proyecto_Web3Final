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
        return response()->json([
            'no_leidas' => (clone $query)->whereNull('leido_at')->count(),
            'notificaciones' => $query->orderByDesc('id_notificacion')->limit(50)->get(),
        ]);
    }

    public function leer(Request $request, int $id)
    {
        $updated = DB::table('notificaciones')->where('id_notificacion', $id)->where('id_usuario', $request->user()->id_usuario)
            ->whereNull('leido_at')->update(['leido_at' => now()]);
        abort_unless($updated, 404);
        return response()->json(['message' => 'Notificación marcada como leída.']);
    }

    public function leerTodas(Request $request)
    {
        DB::table('notificaciones')->where('id_usuario', $request->user()->id_usuario)->whereNull('leido_at')->update(['leido_at' => now()]);
        return response()->json(['message' => 'Notificaciones marcadas como leídas.']);
    }
}
