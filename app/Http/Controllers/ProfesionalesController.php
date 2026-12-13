<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;

class ProfesionalesController extends Controller
{
    public function propio(Request $request)
    {
        abort_unless($request->user()->rol === 'abogado', 403);
        $lawyer = DB::table('abogados')->where('id_usuario', $request->user()->id_usuario)->first();
        abort_unless($lawyer, 404);
        return response()->json([
            'perfil' => collect($lawyer)->except(['qr_pago_path'])->all(),
            'especialidades' => DB::table('especialidades')->where('estado', 'activo')->orderBy('nombre')->get(['id_especialidad', 'nombre']),
            'especialidades_seleccionadas' => DB::table('abogado_especialidad as ae')
                ->join('especialidades as e', 'e.id_especialidad', '=', 'ae.id_especialidad')
                ->where('ae.id_abogado', $lawyer->id_abogado)->where('e.estado', 'activo')
                ->orderBy('e.nombre')->get(['e.id_especialidad', 'e.nombre']),
            'documentos' => DB::table('documentos_abogado')->where('id_abogado', $lawyer->id_abogado)->orderByDesc('id_documento')->get()
                ->map(fn ($doc) => ['id_documento' => $doc->id_documento, 'tipo_documento' => $doc->tipo_documento, 'nombre_archivo' => $doc->nombre_archivo, 'estado_revision' => $doc->estado_revision, 'fecha_subida' => $doc->fecha_subida, 'url' => route('api.abogado.documentos.show', ['id' => $doc->id_documento], false)]),
        ]);
    }

    public function actualizar(Request $request)
    {
        abort_unless($request->user()->rol === 'abogado', 403);
        $data = $request->validate([
            'numero_matricula' => ['required', 'string', 'max:100'], 'descripcion' => ['nullable', 'string', 'max:10000'],
            'experiencia_anios' => ['required', 'integer', 'between:0,80'], 'ciudad' => ['required', 'string', 'max:100'],
            'telefono_profesional' => ['nullable', 'string', 'max:20'],
            'especialidades' => ['sometimes', 'array', 'max:30'],
            'especialidades.*' => ['integer', 'distinct', Rule::exists('especialidades', 'id_especialidad')->where('estado', 'activo')],
        ]);
        $lawyer = DB::table('abogados')->where('id_usuario', $request->user()->id_usuario)->first();
        abort_unless($lawyer, 404);
        $specialtyIds = $data['especialidades'] ?? null;
        unset($data['especialidades']);

        DB::transaction(function () use ($data, $lawyer, $specialtyIds) {
            DB::table('abogados')->where('id_abogado', $lawyer->id_abogado)->update($data);
            if ($specialtyIds !== null) {
                DB::table('abogado_especialidad')->where('id_abogado', $lawyer->id_abogado)->delete();
                foreach (array_unique(array_map('intval', $specialtyIds)) as $specialtyId) {
                    DB::table('abogado_especialidad')->insert([
                        'id_abogado' => $lawyer->id_abogado,
                        'id_especialidad' => $specialtyId,
                    ]);
                }
            }
        });

        return response()->json(['message' => 'Perfil profesional actualizado.']);
    }

    public function subirDocumento(Request $request)
    {
        abort_unless($request->user()->rol === 'abogado', 403);
        $data = $request->validate([
            'tipo_documento' => ['required', 'string', 'in:Matrícula,Identidad,Título profesional,Otro'],
            'archivo' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'],
        ]);
        $lawyer = DB::table('abogados')->where('id_usuario', $request->user()->id_usuario)->first();
        abort_unless($lawyer, 404);
        $path = $data['archivo']->store('documentos-abogado/'.$lawyer->id_abogado, 'private');
        try {
            DB::table('documentos_abogado')->insert([
                'id_abogado' => $lawyer->id_abogado, 'tipo_documento' => $data['tipo_documento'],
                'nombre_archivo' => mb_substr($data['archivo']->getClientOriginalName(), 0, 255), 'ruta_archivo' => $path,
                'estado_revision' => 'pendiente',
            ]);
        } catch (\Throwable $e) {
            Storage::disk('private')->delete($path);
            throw $e;
        }
        return response()->json(['message' => 'Documento enviado para revisión.'], 201);
    }

    public function documento(Request $request, int $id)
    {
        abort_unless(in_array($request->user()->rol, ['abogado', 'administrador'], true), 403);
        $doc = DB::table('documentos_abogado as d')->join('abogados as a', 'a.id_abogado', '=', 'd.id_abogado')->where('d.id_documento', $id)->select('d.*', 'a.id_usuario')->first();
        abort_unless($doc, 404);
        abort_unless($request->user()->rol === 'administrador' || (int) $doc->id_usuario === (int) $request->user()->id_usuario, 404);
        abort_unless(Storage::disk('private')->exists($doc->ruta_archivo), 404);
        return Storage::disk('private')->download($doc->ruta_archivo, $doc->nombre_archivo);
    }

    public function publico(int $id)
    {
        $driver = DB::connection()->getDriverName();
        $hiddenReviewText = $driver === 'sqlite' ? "('Moderación reseña #' || r.id_resena || ': oculta%')" : "CONCAT('Moderación reseña #', r.id_resena, ': oculta%')";
        $visibleReviewText = $driver === 'sqlite' ? "('Moderación reseña #' || r.id_resena || ': visible%')" : "CONCAT('Moderación reseña #', r.id_resena, ': visible%')";
        $lawyer = DB::table('abogados as a')->join('usuarios as u', 'u.id_usuario', '=', 'a.id_usuario')
            ->where('a.id_abogado', $id)->where('a.estado_aprobacion', 'aprobado')->where('u.estado', 'activo')
            ->select('a.id_abogado', 'a.descripcion', 'a.experiencia_anios as experiencia', 'a.ciudad', 'u.nombre', 'u.apellido', 'u.correo')->first();
        abort_unless($lawyer, 404);
        $email = (string) $lawyer->correo;
        $lawyer->es_demo = (str_starts_with($email, 'demo-v1-') && str_ends_with($email, '@legalconecta.test'))
            || $email === 'abogado.stage51@example.test';
        unset($lawyer->correo);
        $lawyer->especialidades = DB::table('abogado_especialidad as ae')->join('especialidades as e', 'e.id_especialidad', '=', 'ae.id_especialidad')
            ->where('ae.id_abogado', $id)->where('e.estado', 'activo')->orderBy('e.nombre')->pluck('e.nombre');
        $lawyer->servicios = DB::table('servicios')->where('id_abogado', $id)->where('estado', 'activo')->orderBy('titulo')->get(['id_servicio', 'titulo', 'descripcion', 'precio_referencial']);
        $dayNames = [1 => 'Lunes', 2 => 'Martes', 3 => 'Miércoles', 4 => 'Jueves', 5 => 'Viernes', 6 => 'Sábado', 7 => 'Domingo'];
        $lawyer->disponibilidad = Schema::hasTable('disponibilidad_abogado')
            ? DB::table('disponibilidad_abogado')->where('id_abogado', $id)->where('activo', true)->orderBy('dia_semana')->orderBy('hora_inicio')->get(['dia_semana', 'hora_inicio', 'hora_fin'])->map(function ($slot) use ($dayNames) {
                return ['dia' => $dayNames[(int) $slot->dia_semana] ?? 'Día sin definir', 'hora_inicio' => substr($slot->hora_inicio, 0, 5), 'hora_fin' => substr($slot->hora_fin, 0, 5), 'zona_horaria' => 'Bolivia (UTC−4)'];
            })
            : collect();
        $lawyer->resenas = DB::table('resenas as r')->join('solicitudes as sol', 'sol.id_solicitud', '=', 'r.id_solicitud')->join('servicios as s', 's.id_servicio', '=', 'sol.id_servicio')
            ->join('clientes as c', 'c.id_cliente', '=', 'sol.id_cliente')->join('usuarios as u', 'u.id_usuario', '=', 'c.id_usuario')
            ->whereNotExists(function ($query) use ($hiddenReviewText, $visibleReviewText) {
                $query->selectRaw('1')->from('acciones_admin as ocultar')->where('ocultar.tipo_accion', 'eliminar')
                    ->whereRaw("ocultar.descripcion LIKE {$hiddenReviewText}")
                    ->whereRaw("ocultar.id_accion > COALESCE((SELECT MAX(restaurar.id_accion) FROM acciones_admin restaurar WHERE restaurar.tipo_accion = 'habilitar' AND restaurar.descripcion LIKE {$visibleReviewText}), 0)");
            })
            ->where('s.id_abogado', $id)->orderByDesc('r.fecha_resena')->limit(50)
            ->get(['r.calificacion', 'r.comentario', 'r.fecha_resena', 'u.nombre as cliente_nombre']);
        $lawyer->total_resenas = $lawyer->resenas->count();
        $lawyer->calificacion = $lawyer->total_resenas ? round((float) $lawyer->resenas->avg('calificacion'), 1) : null;
        return response()->json(['abogado' => $lawyer]);
    }
}
