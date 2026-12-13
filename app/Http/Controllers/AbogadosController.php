<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AbogadosController extends Controller
{
    public function listar(Request $request)
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'especialidad' => ['nullable', 'string', 'max:100'],
            'especialidad_id' => ['nullable', 'integer', 'min:1'],
            'ciudad' => ['nullable', 'string', 'max:100'],
            'experiencia_min' => ['nullable', 'integer', 'between:0,80'],
            'calificacion_min' => ['nullable', 'numeric', 'between:0,5'],
            'ordenar' => ['nullable', 'in:nombre,calificacion,experiencia,resenas'],
        ]);

        try {
            $driver = DB::connection()->getDriverName();
            $fullName = $driver === 'sqlite' ? "TRIM(u.nombre || ' ' || u.apellido)" : "CONCAT(u.nombre, ' ', u.apellido)";
            $specialtyConcat = $driver === 'sqlite' ? 'GROUP_CONCAT(DISTINCT es.nombre)' : "GROUP_CONCAT(DISTINCT es.nombre ORDER BY es.nombre SEPARATOR ', ')";
            $hiddenReviewText = $driver === 'sqlite' ? "('Moderación reseña #' || re.id_resena || ': oculta%')" : "CONCAT('Moderación reseña #', re.id_resena, ': oculta%')";
            $visibleReviewText = $driver === 'sqlite' ? "('Moderación reseña #' || re.id_resena || ': visible%')" : "CONCAT('Moderación reseña #', re.id_resena, ': visible%')";
            $bindings = [];
            $where = '';
            if (!empty($filters['q'])) {
                $where .= " AND {$fullName} LIKE ?";
                $bindings[] = '%'.trim($filters['q']).'%';
            }
            if (!empty($filters['ciudad'])) {
                $where .= ' AND a.ciudad LIKE ?';
                $bindings[] = '%'.trim($filters['ciudad']).'%';
            }
            if (isset($filters['experiencia_min'])) {
                $where .= ' AND a.experiencia_anios >= ?';
                $bindings[] = (int) $filters['experiencia_min'];
            }
            if (isset($filters['calificacion_min'])) {
                $where .= ' AND COALESCE(r.calificacion, 0) >= ?';
                $bindings[] = (float) $filters['calificacion_min'];
            }
            if (!empty($filters['especialidad_id'])) {
                $where .= ' AND EXISTS (SELECT 1 FROM abogado_especialidad af JOIN especialidades ef ON ef.id_especialidad = af.id_especialidad WHERE af.id_abogado = a.id_abogado AND ef.id_especialidad = ? AND ef.estado = ?)';
                $bindings[] = (int) $filters['especialidad_id'];
                $bindings[] = 'activo';
            } elseif (!empty($filters['especialidad'])) {
                $where .= ' AND EXISTS (SELECT 1 FROM abogado_especialidad af JOIN especialidades ef ON ef.id_especialidad = af.id_especialidad WHERE af.id_abogado = a.id_abogado AND ef.nombre = ? AND ef.estado = ?)';
                $bindings[] = trim($filters['especialidad']);
                $bindings[] = 'activo';
            }

            $order = match ($filters['ordenar'] ?? 'nombre') {
                'calificacion' => 'r.calificacion DESC, r.total_resenas DESC, u.nombre, u.apellido',
                'experiencia' => 'a.experiencia_anios DESC, u.nombre, u.apellido',
                'resenas' => 'r.total_resenas DESC, u.nombre, u.apellido',
                default => 'u.nombre, u.apellido',
            };

            $sql = "
                SELECT a.id_abogado, {$fullName} AS nombre,
                    CASE WHEN u.correo LIKE 'demo-v1-%@legalconecta.test' OR u.correo = 'abogado.stage51@example.test' THEN 1 ELSE 0 END AS es_demo,
                    a.ciudad, a.descripcion, a.experiencia_anios AS experiencia,
                    COALESCE(e.especialidades, '') AS especialidades,
                    r.calificacion, COALESCE(r.total_resenas, 0) AS total_resenas
                FROM abogados a
                INNER JOIN usuarios u ON u.id_usuario = a.id_usuario
                LEFT JOIN (
                    SELECT ae.id_abogado, {$specialtyConcat} AS especialidades
                    FROM abogado_especialidad ae INNER JOIN especialidades es ON es.id_especialidad = ae.id_especialidad
                    WHERE es.estado = 'activo' GROUP BY ae.id_abogado
                ) e ON e.id_abogado = a.id_abogado
                LEFT JOIN (
                    SELECT s.id_abogado, ROUND(AVG(re.calificacion), 1) AS calificacion, COUNT(re.id_resena) AS total_resenas
                    FROM resenas re
                    INNER JOIN solicitudes sol ON sol.id_solicitud = re.id_solicitud
                    INNER JOIN servicios s ON s.id_servicio = sol.id_servicio
                    WHERE NOT EXISTS (
                        SELECT 1 FROM acciones_admin ocultar
                        WHERE ocultar.tipo_accion = 'eliminar'
                            AND ocultar.descripcion LIKE {$hiddenReviewText}
                            AND ocultar.id_accion > COALESCE((
                                SELECT MAX(restaurar.id_accion) FROM acciones_admin restaurar
                                WHERE restaurar.tipo_accion = 'habilitar'
                                    AND restaurar.descripcion LIKE {$visibleReviewText}
                            ), 0)
                    ) GROUP BY s.id_abogado
                ) r ON r.id_abogado = a.id_abogado
                WHERE a.estado_aprobacion = 'aprobado' AND u.estado = 'activo' {$where}
                ORDER BY {$order}
            ";

            $abogados = DB::select($sql, $bindings);
            foreach ($abogados as $abogado) {
                $abogado->es_demo = (bool) $abogado->es_demo;
                $abogado->id_abogado = (int) $abogado->id_abogado;
                $abogado->experiencia = (int) $abogado->experiencia;
                $abogado->total_resenas = (int) $abogado->total_resenas;
                $abogado->calificacion = $abogado->calificacion !== null ? (float) $abogado->calificacion : null;
            }

            return response()->json([
                'abogados' => $abogados,
                'filtros' => [
                    'especialidades' => DB::table('especialidades')->where('estado', 'activo')->orderBy('nombre')->get(['id_especialidad', 'nombre']),
                    'ciudades' => DB::table('abogados as a')->join('usuarios as u', 'u.id_usuario', '=', 'a.id_usuario')
                        ->where('a.estado_aprobacion', 'aprobado')->where('u.estado', 'activo')->whereNotNull('a.ciudad')
                        ->where('a.ciudad', '<>', '')->distinct()->orderBy('a.ciudad')->pluck('a.ciudad'),
                ],
            ])->header('Cache-Control', 'no-store');
        } catch (\Throwable $e) {
            report($e);
            return response()->json(['error' => 'No se pudo consultar el listado de abogados.'], 503);
        }
    }
}
