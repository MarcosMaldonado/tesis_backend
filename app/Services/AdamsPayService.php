<?php
namespace App\Services;
use App\Models\Pago;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
class AdamsPayService {
    public function createDebt(array $data): array {
        if (config('services.adamspay.mock', true)) { $id='DEMO-'.Str::upper(Str::random(10)); return ['debt_id'=>$id,'pay_url'=>config('app.frontend_url').'/pagos/demo/'.$id,'raw'=>['mode'=>'mock']]; }
        $response=Http::withToken(config('services.adamspay.api_key'))->post(rtrim(config('services.adamspay.base_url'),'/').'/debts',$data)->throw()->json();
        return ['debt_id'=>$response['debt']['id'] ?? $response['id'],'pay_url'=>$response['debt']['payUrl'] ?? $response['payUrl'],'raw'=>$response];
    }
    public function validSignature(string $raw, ?string $signature): bool { $secret=(string)config('services.adamspay.webhook_secret'); return config('services.adamspay.mock',true) || ($secret!=='' && $signature && hash_equals(hash_hmac('sha256',$raw,$secret),$signature)); }
    public function markPaid(Pago $pago,array $payload): Pago { $pago->update(['estado_pago'=>'pagado','fecha_pago'=>now(),'respuesta_webhook_json'=>$payload]); return $pago->refresh(); }
}
