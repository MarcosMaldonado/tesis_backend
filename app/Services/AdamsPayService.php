<?php
namespace App\Services;
use App\Models\Pago;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
class AdamsPayService {
    public function createDebt(array $data): array {
        if (config('services.adamspay.mock', true)) { $id='DEMO-'.Str::upper(Str::random(10)); return ['debt_id'=>$id,'pay_url'=>config('app.frontend_url').'/pagos/demo/'.$id,'raw'=>['mode'=>'mock']]; }
        abort_unless(config('services.adamspay.live_enabled',false),503,'Los cobros reales requieren validar el contrato de AdamsPay.');
        $response=Http::withToken(config('services.adamspay.api_key'))->post(rtrim(config('services.adamspay.base_url'),'/').'/debts',$data)->throw()->json();
        return ['debt_id'=>$response['debt']['id'] ?? $response['id'],'pay_url'=>$response['debt']['payUrl'] ?? $response['payUrl'],'raw'=>$response];
    }
    public function validSignature(string $raw, ?string $signature): bool { $secret=(string)config('services.adamspay.webhook_secret'); return $secret!=='' && $signature && hash_equals(hash_hmac('sha256',$raw,$secret),$signature); }
    public function markPaid(Pago $pago,array $payload): Pago
    {
        return \Illuminate\Support\Facades\DB::transaction(function () use ($pago,$payload) {
            $locked = Pago::whereKey($pago->getKey())->lockForUpdate()->firstOrFail();
            abort_if($locked->origen==='manual',422,'Un cargo manual no se confirma con eventos de la pasarela.');
            if ($locked->estado_pago === 'pagado') return $locked;
            abort_unless($locked->estado_pago === 'pendiente',422,'Este pago no está pendiente.');
            abort_unless(($payload['status'] ?? null) === 'paid',422,'El evento no acredita un pago.');
            $locked->update(['estado_pago'=>'pagado','fecha_pago'=>now(),'respuesta_webhook_json'=>$payload]);
            return $locked->refresh();
        });
    }
}
