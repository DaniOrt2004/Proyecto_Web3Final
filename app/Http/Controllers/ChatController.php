<?php

namespace App\Http\Controllers;

use App\Support\Avisos;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class ChatController extends Controller
{
    private function caso(int $id, int $usuario)
    {
        $caso = DB::table('solicitudes as sol')->join('clientes as c', 'c.id_cliente', '=', 'sol.id_cliente')
            ->join('servicios as s', 's.id_servicio', '=', 'sol.id_servicio')->join('abogados as a', 'a.id_abogado', '=', 's.id_abogado')
            ->where('sol.id_solicitud', $id)->whereIn('sol.estado', ['aceptada', 'finalizada'])
            ->where(fn ($query) => $query->where('c.id_usuario', $usuario)->orWhere('a.id_usuario', $usuario))
            ->select('sol.id_solicitud', 'sol.estado', 'c.id_usuario as cliente_user', 'a.id_usuario as abogado_user')->first();
        abort_unless($caso, 404, 'Caso no disponible.');

        return $caso;
    }

    public function index(Request $request, int $id)
    {
        $this->caso($id, (int) $request->user()->id_usuario);
        $filters = $request->validate(['after' => ['nullable', 'integer', 'min:0']]);
        $query = DB::table('mensajes as m')->join('usuarios as u', 'u.id_usuario', '=', 'm.id_remitente')
            ->where('m.id_solicitud', $id)
            ->select('m.id_mensaje', 'm.id_remitente', 'm.contenido', 'm.tipo', 'm.archivo_path', 'm.nombre_archivo', 'm.leido_at', 'm.fecha_envio', 'u.nombre', 'u.apellido');
        $unread = (clone $query)->where('m.id_remitente', '<>', $request->user()->id_usuario)->whereNull('m.leido_at')->count();
        if (isset($filters['after'])) {
            $query->where('m.id_mensaje', '>', (int) $filters['after']);
            $mensajes = $query->orderBy('m.id_mensaje')->limit(100)->get();
        } else {
            $mensajes = $query->orderByDesc('m.id_mensaje')->limit(100)->get()->reverse()->values();
        }

        return response()->json(['mensajes' => $mensajes, 'no_leidos' => $unread]);
    }

    public function enviar(Request $request, int $id)
    {
        $case = $this->caso($id, (int) $request->user()->id_usuario);
        abort_unless($case->estado === 'aceptada', 422, 'El caso está finalizado y su historial es de solo lectura.');

        $imageRules = ['nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'mimetypes:image/jpeg,image/png,image/webp', 'max:5120', 'required_without_all:contenido,archivo'];
        $attachmentRules = ['nullable', 'file', 'max:10240', function ($attribute, $file, $fail) {
            $extension = strtolower($file->getClientOriginalExtension());
            $mime = strtolower((string) $file->getMimeType());
            $allowed = match ($extension) {
                'jpg', 'jpeg' => $mime === 'image/jpeg',
                'png' => $mime === 'image/png',
                'webp' => $mime === 'image/webp',
                'pdf' => $mime === 'application/pdf',
                'doc' => in_array($mime, ['application/msword', 'application/x-ole-storage', 'application/vnd.ms-office', 'application/cdfv2'], true)
                    && str_starts_with((string) file_get_contents($file->getRealPath(), false, null, 0, 8), "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1"),
                'docx' => in_array($mime, ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip'], true)
                    && $this->isWordDocument($file->getRealPath()),
                default => false,
            };
            if (! $allowed) $fail('El archivo debe coincidir con una imagen válida, PDF o documento Word (.doc o .docx).');
        }, 'required_without_all:contenido,imagen'];
        $data = $request->validate([
            'contenido' => ['nullable', 'string', 'max:5000', 'required_without_all:imagen,archivo'],
            'archivo' => $attachmentRules,
            // Compatibilidad con clientes anteriores que todavía cargan el campo «imagen».
            'imagen' => $imageRules,
        ]);

        $file = $data['archivo'] ?? $data['imagen'] ?? null;
        $path = null;
        try {
            if ($file) {
                $path = $file->store('casos/'.$id.'/mensajes', 'private');
                if (!$path) {
                    throw ValidationException::withMessages(['archivo' => 'No se pudo guardar el archivo. Inténtalo nuevamente.']);
                }
            }

            $recipient = (int) $case->cliente_user === (int) $request->user()->id_usuario
                ? (int) $case->abogado_user
                : (int) $case->cliente_user;
            $type = null;
            $filename = null;
            if ($file) {
                $mime = (string) $file->getMimeType();
                $type = str_starts_with($mime, 'image/') ? 'imagen' : 'documento';
                $originalName = str_replace('\\', '/', $file->getClientOriginalName());
                $filename = basename($originalName);
                $filename = mb_substr(trim(preg_replace('/[\x00-\x1F\x7F]/u', '', $filename) ?? ''), 0, 255);
                $filename = $filename !== '' ? $filename : 'archivo.'.$file->getClientOriginalExtension();
            } else {
                $type = 'texto';
            }

            $messageId = DB::transaction(function () use ($request, $id, $data, $path, $filename, $type, $recipient) {
                $messageId = DB::table('mensajes')->insertGetId([
                    'id_solicitud' => $id,
                    'id_remitente' => $request->user()->id_usuario,
                    'contenido' => $data['contenido'] ?? null,
                    'archivo_path' => $path,
                    'nombre_archivo' => $filename,
                    'tipo' => $type,
                ]);
                $noticeType = $type === 'documento' ? 'documento_recibido' : 'mensaje_nuevo';
                $noticeText = $type === 'documento' ? 'Recibiste un documento en el chat del caso.' : 'Tienes un mensaje nuevo en un caso.';
                Avisos::enviar($recipient, $noticeType, $noticeText, ['id_solicitud' => $id, 'id_mensaje' => $messageId]);

                return $messageId;
            });
        } catch (\Throwable $e) {
            if ($path) {
                Storage::disk('private')->delete($path);
            }
            throw $e;
        }

        return response()->json(['message' => 'Mensaje enviado.', 'id_mensaje' => $messageId], 201);
    }

    public function archivo(Request $request, int $id, int $mensaje)
    {
        $this->caso($id, (int) $request->user()->id_usuario);
        $message = DB::table('mensajes')->where('id_solicitud', $id)->where('id_mensaje', $mensaje)->first();
        abort_unless($message && $message->archivo_path, 404);
        abort_unless(Storage::disk('private')->exists($message->archivo_path), 404);

        $filename = $message->nombre_archivo ?: basename($message->archivo_path);
        if ($message->tipo === 'imagen') {
            return Storage::disk('private')->response($message->archivo_path, $filename, [
                'Content-Disposition' => 'inline; filename="'.addcslashes($filename, '"\\').'"',
                'X-Content-Type-Options' => 'nosniff',
            ]);
        }

        return Storage::disk('private')->download($message->archivo_path, $filename, ['X-Content-Type-Options' => 'nosniff']);
    }

    public function leidos(Request $request, int $id)
    {
        $this->caso($id, (int) $request->user()->id_usuario);
        $readAt = now();
        DB::table('mensajes')->where('id_solicitud', $id)->where('id_remitente', '<>', $request->user()->id_usuario)->whereNull('leido_at')->update(['leido_at' => $readAt]);

        return response()->json(['message' => 'Mensajes marcados como leídos.', 'leido_at' => $readAt->toISOString()]);
    }

    private function isWordDocument(string $path): bool
    {
        if (! class_exists(\ZipArchive::class)) return true;
        $archive = new \ZipArchive();
        if ($archive->open($path) !== true) return false;
        $valid = $archive->locateName('[Content_Types].xml') !== false && $archive->locateName('word/document.xml') !== false;
        $archive->close();

        return $valid;
    }
}
