<?php

namespace App\Http\Controllers;

use App\Models\Usuario;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

class RegistroController extends Controller
{
    public function crear(Request $request)
    {
        $datos = $request->validate([
            'nombre' => ['required', 'string', 'max:100'],
            'apellido' => ['required', 'string', 'max:100'],
            'correo' => ['required', 'email', 'max:150', Rule::unique('usuarios', 'correo')],
            'telefono' => ['nullable', 'string', 'max:20'],
            'contrasena' => ['required', 'string', 'min:8', 'max:255', 'confirmed'],
            'rol' => ['required', Rule::in(['cliente', 'abogado'])],
            'matricula' => ['required_if:rol,abogado', 'nullable', 'string', 'max:100'],
            'ciudad' => ['required_if:rol,abogado', 'nullable', 'string', 'max:100'],
        ], [
            'correo.unique' => 'Este correo ya está registrado.',
            'contrasena.confirmed' => 'Las contraseñas no coinciden.',
            'contrasena.min' => 'La contraseña debe tener al menos 8 caracteres.',
            'matricula.required_if' => 'La matrícula es obligatoria para abogados.',
            'ciudad.required_if' => 'La ciudad es obligatoria para abogados.',
        ]);

        $correo = mb_strtolower(trim($datos['correo']));
        if (Usuario::where('correo', $correo)->exists()) {
            return response()->json(['message' => 'Este correo ya está registrado.', 'errors' => ['correo' => ['Este correo ya está registrado.']]], 422);
        }

        try {
            DB::transaction(function () use ($datos, $correo) {
                $usuario = new Usuario();
                $usuario->nombre = trim($datos['nombre']);
                $usuario->apellido = trim($datos['apellido']);
                $usuario->correo = $correo;
                $usuario->contrasena = Hash::make($datos['contrasena']);
                $usuario->rol = $datos['rol'];
                $usuario->estado = 'activo';
                $usuario->fecha_registro = now();
                $usuario->save();

                if ($datos['rol'] === 'cliente') {
                    DB::table('clientes')->insert([
                        'id_usuario' => $usuario->getKey(),
                        'telefono' => filled($datos['telefono'] ?? null) ? trim($datos['telefono']) : null,
                    ]);
                } else {
                    DB::table('abogados')->insert([
                        'id_usuario' => $usuario->getKey(),
                        'numero_matricula' => trim($datos['matricula']),
                        'ciudad' => trim($datos['ciudad']),
                        'telefono_profesional' => filled($datos['telefono'] ?? null) ? trim($datos['telefono']) : null,
                        'estado_aprobacion' => 'pendiente',
                    ]);
                }
            });
        } catch (\Illuminate\Database\QueryException $e) {
            if (($e->errorInfo[1] ?? null) === 1062) {
                return response()->json(['message' => 'Este correo ya está registrado.'], 422);
            }
            report($e);
            return response()->json(['message' => 'No se pudo completar el registro. Inténtalo nuevamente.'], 500);
        }

        return response()->json([
            'message' => $datos['rol'] === 'abogado'
                ? 'Cuenta creada. Tu perfil quedará disponible cuando el administrador lo apruebe.'
                : 'Cuenta creada correctamente. Ya puedes iniciar sesión.',
            'redirect' => route('login', ['registro' => 'ok'], false),
        ], 201);
    }
}
