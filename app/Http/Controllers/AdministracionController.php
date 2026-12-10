<?php

namespace App\Http\Controllers;

use App\Support\Avisos;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AdministracionController extends Controller
{
    private function autorizar(Request $request): void
    {
        abort_unless($request->user()->rol === 'administrador' && $request->user()->estado === 'activo', 403);
    }

    public function dashboard(Request $request)
    {
        $this->autorizar($request);
        return response()->json([
            'usuarios' => DB::table('usuarios')->count(),
            'clientes' => DB::table('clientes')->count(),
            'abogados' => DB::table('abogados')->count(),
            'abogados_por_estado' => DB::table('abogados')->select('estado_aprobacion as estado', DB::raw('COUNT(*) as total'))->groupBy('estado_aprobacion')->get(),
            'servicios' => DB::table('servicios')->count(),
            'solicitudes_por_estado' => DB::table('solicitudes')->select('estado', DB::raw('COUNT(*) as total'))->groupBy('estado')->get(),
            'resenas' => DB::table('resenas')->count(),
        ]);
    }

    public function abogados(Request $request)
    {
        $this->autorizar($request);
        $query = DB::table('abogados as a')->join('usuarios as u', 'u.id_usuario', '=', 'a.id_usuario')
            ->select('a.*', 'u.nombre', 'u.apellido', 'u.correo', 'u.estado as estado_usuario');
        if ($request->filled('estado')) $query->where('a.estado_aprobacion', (string) $request->input('estado'));
        if ($request->filled('q')) $query->where(function ($sub) use ($request) {
            $term = '%'.(string) $request->input('q').'%';
            $sub->where('u.nombre', 'like', $term)->orWhere('u.apellido', 'like', $term)->orWhere('u.correo', 'like', $term)->orWhere('a.numero_matricula', 'like', $term);
        });
        return response()->json(['abogados' => $query->orderBy('u.apellido')->paginate(30)]);
    }

    public function usuarios(Request $request)
    {
        $this->autorizar($request);
        $query = DB::table('usuarios')->select('id_usuario', 'nombre', 'apellido', 'correo', 'rol', 'estado', 'fecha_registro')
            ->whereIn('rol', ['cliente', 'abogado']);
        if ($request->filled('rol')) $query->where('rol', (string) $request->input('rol'));
        if ($request->filled('q')) {
            $term = '%'.(string) $request->input('q').'%';
            $query->where(fn ($q) => $q->where('nombre', 'like', $term)->orWhere('apellido', 'like', $term)->orWhere('correo', 'like', $term));
        }
        return response()->json(['usuarios' => $query->orderBy('apellido')->paginate(50)]);
    }

    public function servicios(Request $request)
    {
        $this->autorizar($request);
        $query = DB::table('servicios as s')->join('abogados as a', 'a.id_abogado', '=', 's.id_abogado')->join('usuarios as u', 'u.id_usuario', '=', 'a.id_usuario')
            ->select('s.id_servicio', 's.id_abogado', 's.titulo', 's.descripcion', 's.precio_referencial', 's.estado', 's.fecha_publicacion', 'a.estado_aprobacion', 'u.nombre', 'u.apellido');
        if ($request->filled('estado')) $query->where('s.estado', (string) $request->input('estado'));
        return response()->json(['servicios' => $query->orderByDesc('s.fecha_publicacion')->paginate(50)]);
    }

    public function cambiarServicio(Request $request, int $id)
    {
        $this->autorizar($request);
        $data = $request->validate(['estado' => ['required', 'in:activo,inactivo']]);
        return DB::transaction(function () use ($request, $id, $data) {
            $service = DB::table('servicios as s')->join('abogados as a', 'a.id_abogado', '=', 's.id_abogado')
                ->join('usuarios as u', 'u.id_usuario', '=', 'a.id_usuario')->where('s.id_servicio', $id)->lockForUpdate()
                ->select('s.id_servicio', 's.id_abogado', 'a.estado_aprobacion', 'u.estado as usuario_estado')->first();
            abort_unless($service, 404);
            if ($data['estado'] === 'activo') abort_unless($service->estado_aprobacion === 'aprobado' && $service->usuario_estado === 'activo', 422, 'El abogado debe estar aprobado y activo.');
            DB::table('servicios')->where('id_servicio', $id)->update(['estado' => $data['estado']]);
            DB::table('acciones_admin')->insert([
                'id_administrador' => $request->user()->id_usuario, 'id_abogado' => $service->id_abogado,
                'tipo_accion' => $data['estado'] === 'activo' ? 'habilitar' : 'deshabilitar',
                'descripcion' => 'Servicio #'.$id.' '.$data['estado'],
            ]);
            return response()->json(['message' => 'Estado del servicio actualizado.']);
        });
    }

    public function solicitudes(Request $request)
    {
        $this->autorizar($request);
        $query = DB::table('solicitudes as sol')->join('clientes as c', 'c.id_cliente', '=', 'sol.id_cliente')->join('usuarios as uc', 'uc.id_usuario', '=', 'c.id_usuario')
            ->join('servicios as s', 's.id_servicio', '=', 'sol.id_servicio')->join('abogados as a', 'a.id_abogado', '=', 's.id_abogado')->join('usuarios as ua', 'ua.id_usuario', '=', 'a.id_usuario')
            ->select('sol.id_solicitud', 'sol.estado', 'sol.fecha_solicitud', 's.titulo as servicio', 's.id_servicio', 's.id_abogado', 'uc.nombre as cliente_nombre', 'uc.apellido as cliente_apellido', 'ua.nombre as abogado_nombre', 'ua.apellido as abogado_apellido');
        if ($request->filled('estado')) $query->where('sol.estado', (string) $request->input('estado'));
        return response()->json(['solicitudes' => $query->orderByDesc('sol.fecha_solicitud')->paginate(50)]);
    }

    public function resenas(Request $request)
    {
        $this->autorizar($request);
        $query = DB::table('resenas as r')->join('solicitudes as sol', 'sol.id_solicitud', '=', 'r.id_solicitud')->join('servicios as s', 's.id_servicio', '=', 'sol.id_servicio')
            ->join('abogados as a', 'a.id_abogado', '=', 's.id_abogado')->join('clientes as c', 'c.id_cliente', '=', 'sol.id_cliente')->join('usuarios as u', 'u.id_usuario', '=', 'c.id_usuario')
            ->select('r.id_resena', 'r.id_solicitud', 'r.calificacion', 'r.comentario', 'r.fecha_resena', 's.titulo as servicio', 'a.id_abogado', 'u.nombre as cliente_nombre', 'u.apellido as cliente_apellido')
            ->selectRaw("CASE WHEN COALESCE((SELECT MAX(h.id_accion) FROM acciones_admin h WHERE h.tipo_accion = 'eliminar' AND h.descripcion = CONCAT('Moderación reseña #', r.id_resena, ': oculta')), 0) > COALESCE((SELECT MAX(v.id_accion) FROM acciones_admin v WHERE v.tipo_accion = 'habilitar' AND v.descripcion = CONCAT('Moderación reseña #', r.id_resena, ': visible')), 0) THEN 'oculta' ELSE 'visible' END AS estado_moderacion");
        return response()->json(['resenas' => $query->orderByDesc('r.fecha_resena')->paginate(50)]);
    }

    public function moderarResena(Request $request, int $id)
    {
        $this->autorizar($request);
        $data = $request->validate(['estado_moderacion' => ['required', 'in:visible,oculta']]);
        $review = DB::table('resenas as r')->join('solicitudes as sol', 'sol.id_solicitud', '=', 'r.id_solicitud')->join('servicios as s', 's.id_servicio', '=', 'sol.id_servicio')
            ->where('r.id_resena', $id)->select('r.id_resena', 's.id_abogado')->first();
        abort_unless($review, 404);
        DB::table('acciones_admin')->insert([
            'id_administrador' => $request->user()->id_usuario, 'id_abogado' => $review->id_abogado,
            'tipo_accion' => $data['estado_moderacion'] === 'oculta' ? 'eliminar' : 'habilitar',
            'descripcion' => 'Moderación reseña #'.$id.': '.$data['estado_moderacion'],
        ]);
        return response()->json(['message' => $data['estado_moderacion'] === 'oculta' ? 'Reseña ocultada del perfil público.' : 'Reseña restaurada en el perfil público.']);
    }

    public function decision(Request $request, int $id)
    {
        $this->autorizar($request);
        $data = $request->validate(['estado_aprobacion' => ['required', 'in:aprobado,rechazado'], 'descripcion' => ['nullable', 'string', 'max:1000']]);
        return DB::transaction(function () use ($request, $id, $data) {
            $abogado = DB::table('abogados')->where('id_abogado', $id)->lockForUpdate()->first();
            abort_unless($abogado, 404);
            DB::table('abogados')->where('id_abogado', $id)->update([
                'estado_aprobacion' => $data['estado_aprobacion'],
                'fecha_aprobacion' => $data['estado_aprobacion'] === 'aprobado' ? now() : null,
            ]);
            DB::table('acciones_admin')->insert([
                'id_administrador' => $request->user()->id_usuario,
                'id_abogado' => $id,
                'tipo_accion' => $data['estado_aprobacion'] === 'aprobado' ? 'aprobar' : 'rechazar',
                'descripcion' => $data['descripcion'] ?? ('Estado profesional: '.$data['estado_aprobacion']),
            ]);
            $abogadoUser = DB::table('abogados')->where('id_abogado', $id)->value('id_usuario');
            Avisos::enviar((int) $abogadoUser, 'estado_abogado', 'El administrador actualizó tu estado profesional a: '.$data['estado_aprobacion'].'.');
            return response()->json(['message' => 'Estado profesional actualizado.']);
        });
    }

    public function estadoUsuario(Request $request, int $id)
    {
        $this->autorizar($request);
        $data = $request->validate(['estado' => ['required', 'in:activo,inactivo']]);
        abort_if((int) $request->user()->id_usuario === $id, 422, 'No puedes desactivar tu propia cuenta.');
        $target = DB::table('usuarios')->where('id_usuario', $id)->first();
        abort_unless($target && $target->rol !== 'administrador', 404);
        DB::transaction(function () use ($request, $id, $target, $data) {
            DB::table('usuarios')->where('id_usuario', $id)->update(['estado' => $data['estado']]);
            $lawyerId = DB::table('abogados')->where('id_usuario', $id)->value('id_abogado');
            DB::table('acciones_admin')->insert([
                'id_administrador' => $request->user()->id_usuario, 'id_abogado' => $lawyerId,
                'tipo_accion' => $data['estado'] === 'activo' ? 'habilitar' : 'deshabilitar',
                'descripcion' => ($target->rol === 'abogado' ? 'Cuenta profesional' : 'Cuenta cliente').' '.$id.' '.$data['estado'],
            ]);
        });
        return response()->json(['message' => 'Estado de cuenta actualizado.']);
    }

    public function documentos(Request $request, int $id)
    {
        $this->autorizar($request);
        $docs = DB::table('documentos_abogado as d')->join('abogados as a', 'a.id_abogado', '=', 'd.id_abogado')->join('usuarios as u', 'u.id_usuario', '=', 'a.id_usuario')
            ->where('d.id_abogado', $id)->orderByDesc('d.fecha_subida')
            ->get(['d.id_documento', 'd.tipo_documento', 'd.nombre_archivo', 'd.estado_revision', 'd.fecha_subida', 'u.nombre', 'u.apellido'])
            ->map(fn ($doc) => [...(array) $doc, 'url' => '/api-abogado/documentos/'.$doc->id_documento]);
        return response()->json(['documentos' => $docs]);
    }

    public function revisarDocumento(Request $request, int $id)
    {
        $this->autorizar($request);
        $data = $request->validate(['estado_revision' => ['required', 'in:aprobado,rechazado']]);
        $document = DB::table('documentos_abogado')->where('id_documento', $id)->first();
        abort_unless($document, 404);
        DB::transaction(function () use ($request, $id, $document, $data) {
            DB::table('documentos_abogado')->where('id_documento', $id)->update(['estado_revision' => $data['estado_revision']]);
            DB::table('acciones_admin')->insert([
                'id_administrador' => $request->user()->id_usuario, 'id_abogado' => $document->id_abogado,
                'tipo_accion' => $data['estado_revision'] === 'aprobado' ? 'aprobar' : 'rechazar', 'descripcion' => 'Documento '.$document->tipo_documento.' '.$data['estado_revision'],
            ]);
            $lawyerUser = DB::table('abogados')->where('id_abogado', $document->id_abogado)->value('id_usuario');
            Avisos::enviar((int) $lawyerUser, 'documento_revisado', 'El estado de un documento profesional fue actualizado.', ['id_documento' => $id]);
        });
        return response()->json(['message' => 'Documento revisado.']);
    }
}
