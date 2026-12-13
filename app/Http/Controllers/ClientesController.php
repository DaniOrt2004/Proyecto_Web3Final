<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ClientesController extends Controller
{
    public function propio(Request $request)
    {
        abort_unless($request->user()->rol === 'cliente', 403);

        $perfil = DB::table('usuarios as u')
            ->join('clientes as c', 'c.id_usuario', '=', 'u.id_usuario')
            ->where('u.id_usuario', $request->user()->id_usuario)
            ->first(['u.nombre', 'u.apellido', 'u.correo', 'c.telefono', 'c.direccion']);

        abort_unless($perfil, 404);

        return response()->json(['perfil' => $perfil]);
    }

    public function actualizar(Request $request)
    {
        abort_unless($request->user()->rol === 'cliente', 403);

        $userId = (int) $request->user()->id_usuario;
        $data = $request->validate([
            'nombre' => ['required', 'string', 'max:100'],
            'apellido' => ['required', 'string', 'max:100'],
            'correo' => ['required', 'email', 'max:150', Rule::unique('usuarios', 'correo')->ignore($userId, 'id_usuario')],
            'telefono' => ['nullable', 'string', 'max:20', 'regex:/^[0-9+() .-]*$/'],
            'direccion' => ['nullable', 'string', 'max:200'],
        ]);

        DB::transaction(function () use ($userId, $data) {
            DB::table('usuarios')->where('id_usuario', $userId)->update([
                'nombre' => trim($data['nombre']),
                'apellido' => trim($data['apellido']),
                'correo' => mb_strtolower(trim($data['correo'])),
            ]);
            DB::table('clientes')->where('id_usuario', $userId)->update([
                'telefono' => $data['telefono'] ?? null,
                'direccion' => $data['direccion'] ?? null,
            ]);
        });

        return response()->json(['message' => 'Tus datos personales se actualizaron correctamente.']);
    }
}
