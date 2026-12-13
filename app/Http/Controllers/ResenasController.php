<?php

namespace App\Http\Controllers;

use App\Support\Avisos;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ResenasController extends Controller
{
    public function crear(Request $request)
    {
        abort_unless($request->user()->rol === 'cliente', 403);
        $data = $request->validate([
            'id_solicitud' => ['required', 'integer', 'min:1'],
            'calificacion' => ['required', 'integer', 'between:1,5'],
            'comentario' => ['nullable', 'string', 'max:5000'],
        ]);
        $cliente = DB::table('clientes')->where('id_usuario', $request->user()->id_usuario)->first();
        abort_unless($cliente, 403);
        $sol = DB::table('solicitudes')->where('id_solicitud', $data['id_solicitud'])->where('id_cliente', $cliente->id_cliente)->first();
        abort_unless($sol && $sol->estado === 'finalizada', 403, 'Solo puedes reseñar un servicio finalizado propio.');
        if (DB::table('resenas')->where('id_solicitud', $sol->id_solicitud)->exists()) {
            return response()->json(['message' => 'Esta solicitud ya tiene una reseña.'], 422);
        }
        try {
            DB::table('resenas')->insert(['id_solicitud' => $sol->id_solicitud, 'calificacion' => $data['calificacion'], 'comentario' => $data['comentario'] ?? null]);
        } catch (\Illuminate\Database\QueryException $e) {
            if ($e->getCode() === '23000' || ($e->errorInfo[1] ?? null) === 1062) return response()->json(['message' => 'Esta solicitud ya tiene una reseña.'], 422);
            throw $e;
        }
        $abogado = DB::table('solicitudes as sol')->join('servicios as s', 's.id_servicio', '=', 'sol.id_servicio')->join('abogados as a', 'a.id_abogado', '=', 's.id_abogado')->where('sol.id_solicitud', $sol->id_solicitud)->first(['a.id_usuario', 'a.id_abogado']);
        Avisos::enviar((int) $abogado->id_usuario, 'resena_nueva', 'Recibiste una nueva reseña.', ['id_solicitud' => $sol->id_solicitud, 'id_abogado' => $abogado->id_abogado]);
        return response()->json(['message' => 'Reseña registrada.'], 201);
    }
}
