<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ServiciosController extends Controller
{
    public function index(Request $request)
    {
        $abogado = DB::table('abogados')->where('id_usuario', $request->user()->id_usuario)->first();
        if ($request->user()->rol === 'abogado') {
            abort_unless($abogado, 403);
            return response()->json(['servicios' => DB::table('servicios')->where('id_abogado', $abogado->id_abogado)->orderByDesc('id_servicio')->get()]);
        }

        $servicios = DB::table('servicios as s')
            ->join('abogados as a', 'a.id_abogado', '=', 's.id_abogado')
            ->join('usuarios as u', 'u.id_usuario', '=', 'a.id_usuario')
            ->where('s.estado', 'activo')->where('a.estado_aprobacion', 'aprobado')->where('u.estado', 'activo')
            ->select('s.*', 'a.ciudad', 'a.id_abogado', 'u.nombre', 'u.apellido')->orderByDesc('s.id_servicio')->get();
        return response()->json(['servicios' => $servicios]);
    }

    public function guardar(Request $request, ?int $id = null)
    {
        abort_unless($request->user()->rol === 'abogado', 403);
        $datos = $request->validate([
            'titulo' => ['required', 'string', 'max:150'],
            'descripcion' => ['required', 'string', 'max:10000'],
            'precio_referencial' => ['nullable', 'numeric', 'min:0', 'max:99999999.99'],
            'estado' => ['sometimes', 'in:activo,inactivo'],
        ]);
        $abogado = DB::table('abogados')->where('id_usuario', $request->user()->id_usuario)->first();
        abort_unless($abogado, 403);
        if (($datos['estado'] ?? null) === 'activo') {
            abort_unless($abogado->estado_aprobacion === 'aprobado' && $request->user()->estado === 'activo', 403, 'El perfil debe estar aprobado para ofrecer servicios.');
        }
        if ($id !== null) {
            $service = DB::table('servicios')->where('id_servicio', $id)->where('id_abogado', $abogado->id_abogado)->first();
            abort_unless($service, 404);
            DB::table('servicios')->where('id_servicio', $id)->update($datos);
        } else {
            abort_unless($abogado->estado_aprobacion === 'aprobado' && $request->user()->estado === 'activo', 403, 'El perfil debe estar aprobado para ofrecer servicios.');
            $datos += ['id_abogado' => $abogado->id_abogado, 'estado' => 'activo'];
            DB::table('servicios')->insert($datos);
        }
        return response()->json(['message' => 'Servicio guardado correctamente.']);
    }
}
