<?php

namespace App\Http\Controllers;

use App\Support\Avisos;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class PagosController extends Controller
{
    private function caso(int $id, int $userId)
    {
        $caso = DB::table('solicitudes as sol')->join('clientes as c', 'c.id_cliente', '=', 'sol.id_cliente')
            ->join('servicios as s', 's.id_servicio', '=', 'sol.id_servicio')->join('abogados as a', 'a.id_abogado', '=', 's.id_abogado')
            ->where('sol.id_solicitud', $id)->whereIn('sol.estado', ['aceptada', 'finalizada'])
            ->where(fn ($q) => $q->where('c.id_usuario', $userId)->orWhere('a.id_usuario', $userId))
            ->select('sol.*', 'c.id_cliente', 'c.id_usuario as cliente_user', 'a.id_abogado', 'a.id_usuario as abogado_user', 'a.qr_pago_path')->first();
        abort_unless($caso, 404, 'Caso no disponible.');
        return $caso;
    }

    private function centavos($amount): int
    {
        $parts = explode('.', number_format((float) $amount, 2, '.', ''));
        return ((int) $parts[0] * 100) + (int) $parts[1];
    }

    private function totales(int $caseId): array
    {
        $confirmed = number_format((float) DB::table('pagos')->where('id_solicitud', $caseId)->where('estado', 'confirmado')->sum('monto'), 2, '.', '');
        $pending = number_format((float) DB::table('pagos')->where('id_solicitud', $caseId)->where('estado', 'pendiente')->sum('monto'), 2, '.', '');
        return ['pagado' => $confirmed, 'pendiente_revision' => $pending];
    }

    public function acuerdo(Request $request, int $id)
    {
        abort_unless($request->user()->rol === 'abogado', 403);
        $data = $request->validate(['monto_acordado' => ['required', 'numeric', 'decimal:0,2', 'gt:0', 'max:99999999.99']]);
        return DB::transaction(function () use ($request, $id, $data) {
            $case = $this->caso($id, (int) $request->user()->id_usuario);
            abort_unless((int) $case->abogado_user === (int) $request->user()->id_usuario && $case->estado === 'aceptada', 403);
            $locked = DB::table('solicitudes')->where('id_solicitud', $id)->lockForUpdate()->first();
            $totals = $this->totales($id);
            abort_if($this->centavos($totals['pagado']) + $this->centavos($totals['pendiente_revision']) > $this->centavos($data['monto_acordado']), 422, 'El monto no puede ser menor que los pagos registrados.');
            DB::table('solicitudes')->where('id_solicitud', $id)->update(['monto_acordado' => $data['monto_acordado']]);
            return response()->json(['message' => 'Monto acordado actualizado.']);
        });
    }

    public function qr(Request $request)
    {
        abort_unless($request->user()->rol === 'abogado', 403);
        $data = $request->validate(['qr' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120']]);
        $lawyer = DB::table('abogados')->where('id_usuario', $request->user()->id_usuario)->first();
        abort_unless($lawyer, 403);
        $path = $data['qr']->store('pagos-qr/'.$lawyer->id_abogado, 'private');
        DB::table('abogados')->where('id_abogado', $lawyer->id_abogado)->update(['qr_pago_path' => $path]);
        return response()->json(['message' => 'QR bancario actualizado.']);
    }

    public function verQr(Request $request, int $id)
    {
        $case = $this->caso($id, (int) $request->user()->id_usuario);
        abort_unless($case->qr_pago_path && Storage::disk('private')->exists($case->qr_pago_path), 404);
        return Storage::disk('private')->response($case->qr_pago_path);
    }

    public function index(Request $request, int $id)
    {
        $this->caso($id, (int) $request->user()->id_usuario);
        $totals = $this->totales($id);
        $amount = DB::table('solicitudes')->where('id_solicitud', $id)->value('monto_acordado');
        $confirmed = $this->centavos($totals['pagado']);
        $balance = $amount === null ? null : max(0, $this->centavos($amount) - $confirmed);
        $payments = DB::table('pagos')->where('id_solicitud', $id)->orderByDesc('id_pago')->get()->map(fn ($p) => [
            'id_pago' => $p->id_pago, 'monto' => $p->monto, 'referencia' => $p->referencia,
            'estado' => $p->estado, 'fecha_pago' => $p->fecha_pago,
            'comprobante_url' => route('api.casos.pagos.comprobante', ['id' => $id, 'pago' => $p->id_pago], false),
        ]);
        return response()->json(['monto_acordado' => $amount, 'pagado' => $totals['pagado'], 'saldo' => $balance === null ? null : number_format($balance / 100, 2, '.', ''), 'pagos' => $payments]);
    }

    public function registrar(Request $request, int $id)
    {
        abort_unless($request->user()->rol === 'cliente', 403);
        $case = $this->caso($id, (int) $request->user()->id_usuario);
        abort_unless((int) $case->cliente_user === (int) $request->user()->id_usuario && $case->estado === 'aceptada', 403);
        $data = $request->validate([
            'monto' => ['required', 'numeric', 'decimal:0,2', 'gt:0', 'max:99999999.99'],
            'comprobante' => ['required', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'mimetypes:image/jpeg,image/png,image/webp,application/pdf', 'max:5120'],
            'referencia' => ['nullable', 'string', 'max:255'],
        ]);
        abort_if($case->monto_acordado === null, 422, 'El abogado debe registrar el monto acordado antes del pago.');
        $path = $data['comprobante']->store('casos/'.$id.'/comprobantes', 'private');
        try {
            $paymentId = DB::transaction(function () use ($request, $id, $case, $data, $path) {
                $lockedCase = DB::table('solicitudes')->where('id_solicitud', $id)->lockForUpdate()->first();
                abort_unless($lockedCase && $lockedCase->estado === 'aceptada' && $lockedCase->monto_acordado !== null, 422, 'El caso cambió o aún no tiene un monto acordado.');
                $totals = $this->totales($id);
                $reserved = $this->centavos($totals['pagado']) + $this->centavos($totals['pendiente_revision']);
                $remaining = $this->centavos($lockedCase->monto_acordado) - $reserved;
                abort_if($this->centavos($data['monto']) > $remaining, 422, 'El pago supera el saldo disponible considerando comprobantes pendientes.');
                $anotherPending = DB::table('pagos')->where('id_solicitud', $id)->where('estado', 'pendiente')->exists();
                abort_if($anotherPending, 422, 'Ya hay un comprobante pendiente de revisión para este caso.');
                $paymentId = DB::table('pagos')->insertGetId([
                    'id_solicitud' => $id, 'id_cliente' => $case->id_cliente, 'monto' => $data['monto'],
                    'comprobante_path' => $path, 'referencia' => $data['referencia'] ?? null, 'estado' => 'pendiente',
                ]);
                Avisos::enviar((int) $case->abogado_user, 'comprobante_recibido', 'Un cliente envió un comprobante de pago.', ['id_solicitud' => $id, 'id_pago' => $paymentId]);

                return $paymentId;
            });
        } catch (\Throwable $e) {
            Storage::disk('private')->delete($path);
            throw $e;
        }
        return response()->json(['message' => 'Comprobante enviado para revisión manual.', 'id_pago' => $paymentId], 201);
    }

    public function revisar(Request $request, int $id, int $pagoId)
    {
        abort_unless($request->user()->rol === 'abogado', 403);
        $data = $request->validate(['estado' => ['required', 'in:confirmado,rechazado']]);
        return DB::transaction(function () use ($request, $id, $pagoId, $data) {
            $case = $this->caso($id, (int) $request->user()->id_usuario);
            abort_unless((int) $case->abogado_user === (int) $request->user()->id_usuario, 403);
            $lockedCase = DB::table('solicitudes')->where('id_solicitud', $id)->lockForUpdate()->first();
            $payment = DB::table('pagos')->where('id_pago', $pagoId)->where('id_solicitud', $id)->lockForUpdate()->first();
            abort_unless($payment && $payment->estado === 'pendiente', 404, 'Comprobante ya revisado o inexistente.');
            if ($data['estado'] === 'confirmado') {
                $confirmed = $this->centavos($this->totales($id)['pagado']);
                abort_if($confirmed + $this->centavos($payment->monto) > $this->centavos($lockedCase->monto_acordado), 422, 'Confirmar este pago excedería el monto acordado.');
            }
            DB::table('pagos')->where('id_pago', $pagoId)->update(['estado' => $data['estado'], 'id_revisor' => $request->user()->id_usuario, 'fecha_revision' => now()]);
            $noticeType = $data['estado'] === 'confirmado' ? 'pago_confirmado' : 'pago_rechazado';
            $noticeText = $data['estado'] === 'confirmado' ? 'El abogado aprobó tu comprobante de pago.' : 'El abogado rechazó tu comprobante de pago.';
            Avisos::enviar((int) $case->cliente_user, $noticeType, $noticeText, ['id_solicitud' => $id, 'id_pago' => $pagoId]);
            return response()->json(['message' => $data['estado'] === 'confirmado' ? 'Comprobante aprobado manualmente; el saldo pendiente se actualizó.' : 'Comprobante rechazado.']);
        });
    }

    public function comprobante(Request $request, int $id, int $pagoId)
    {
        $case = $this->caso($id, (int) $request->user()->id_usuario);
        $payment = DB::table('pagos')->where('id_pago', $pagoId)->where('id_solicitud', $id)->first();
        abort_unless($payment && (int) $payment->id_cliente === (int) $case->id_cliente, 404);
        abort_unless(Storage::disk('private')->exists($payment->comprobante_path), 404);
        return Storage::disk('private')->download($payment->comprobante_path);
    }
}
