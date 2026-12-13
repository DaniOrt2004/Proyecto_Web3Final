<?php

namespace App\Http\Controllers;

use App\Models\Usuario;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AutenticacionController extends Controller
{
    public function formulario()
    {
        return view('login');
    }

    public function ingresar(Request $request)
    {
        $datos = $request->validate([
            'correo' => ['required', 'email', 'max:150'],
            'contrasena' => ['required', 'string', 'max:255'],
        ]);

        $usuario = Usuario::where(
            'correo',
            strtolower(trim($datos['correo']))
        )->first();

        if (
            !$usuario ||
            $usuario->estado !== 'activo' ||
            !in_array($usuario->rol, [
                'cliente',
                'abogado',
                'administrador'
            ], true) ||
            !password_verify(
                $datos['contrasena'],
                $usuario->contrasena
            )
        ) {
            return response()->json([
                'message' => 'Credenciales incorrectas o cuenta inactiva.'
            ], 422);
        }

        Auth::login($usuario);

        $request->session()->regenerate();

        $destino = match ($usuario->rol) {
            'administrador' => route('panel.administracion', [], false),
            'abogado' => route('panel.abogado', [], false),
            'cliente' => route('panel.cliente', [], false),
        };

        return response()->json([
            'message' => 'Sesión iniciada correctamente.',
            'rol' => $usuario->rol,
            'redirect' => $destino,
        ]);
    }

    public function sesion(Request $request)
    {
        $usuario = $request->user();

        if (!$usuario || $usuario->estado !== 'activo') {
            Auth::logout();

            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return response()->json([
                'autenticado' => false
            ], 401);
        }

        return response()->json([
            'autenticado' => true,
            'usuario' => $usuario->only([
                'id_usuario',
                'nombre',
                'apellido',
                'correo',
                'rol'
            ])
        ]);
    }

    public function salir(Request $request)
    {
        Auth::logout();

        $request->session()->invalidate();

        $request->session()->regenerateToken();

        return redirect()->route('inicio');
    }
}
