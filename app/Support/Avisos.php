<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class Avisos
{
    public static function enviar(int $usuario, string $tipo, string $mensaje, array $datos = []): void
    {
        if (!Schema::hasTable('notificaciones')) return;
        DB::table('notificaciones')->insert([
            'id_usuario' => $usuario, 'tipo' => $tipo, 'mensaje' => $mensaje,
            'datos' => $datos ? json_encode($datos, JSON_UNESCAPED_UNICODE) : null,
        ]);
    }
}
