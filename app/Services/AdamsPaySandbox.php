<?php
namespace App\Services;
use App\Models\{OrdenSaas,Suscripcion};
use Illuminate\Support\Facades\Http;
use Illuminate\Http\Client\ConnectionException;

class AdamsPaySandbox {
    private const BASE='https://staging.adamspay.com/api/v1';
    public function configuration():array {
        $currency=config('services.adamspay.sandbox.currency');
        $validRate=SaasPriceReference::rate()!==null;
        $ready=(bool)config('services.adamspay.sandbox.api_key') && in_array($currency,['USD','PYG'],true) && ($currency!=='PYG' || $validRate);
        return ['habilitado'=>(bool)config('services.adamspay.sandbox.enabled'),'listo'=>$ready,'ambiente'=>'Pruebas',
            'moneda'=>in_array($currency,['USD','PYG'],true)?$currency:null,
            'webhook_listo'=>(bool)(config('services.adamspay.sandbox.app_secret') && config('services.adamspay.sandbox.merchant_id'))];
    }
    public function quote(Suscripcion $s):array {
        $config=$this->configuration();abort_unless($config['listo'],503,'Falta configurar la clave o confirmar moneda/tipo de cambio de pruebas.');
        $usd=$s->precio_acordado;abort_unless($s->moneda==='USD' && is_numeric($usd) && bccomp($usd,'0',2)>0,422,'La suscripción no tiene una tarifa USD válida.');
        $rate=$config['moneda']==='PYG'?SaasPriceReference::rate():null;
        $reference=$rate?SaasPriceReference::forUsd($usd):null;
        abort_if($rate && !$reference,422,'El monto convertido excede el límite admitido.');
        $amount=$reference?$reference['monto']:$usd;
        abort_if(bccomp($amount,'999999999999.99',2)>0,422,'El monto excede el límite admitido.');
        return ['moneda'=>$config['moneda'],'monto'=>$amount,'precio_usd'=>$usd,'tasa_usd_pyg'=>$rate];
    }
    private function client(bool $requireEnabled=true){
        abort_unless((!$requireEnabled || config('services.adamspay.sandbox.enabled')) && config('services.adamspay.sandbox.api_key'),503,'AdamsPay de pruebas no está habilitado.');
        return Http::acceptJson()->withHeaders(['apikey'=>config('services.adamspay.sandbox.api_key')])->connectTimeout(5)->timeout(15)->withoutRedirecting();
    }
    public function probe():array {
        // Read-only diagnostic, deliberately requests a document that this application never creates.
        if(!config('services.adamspay.sandbox.api_key'))return ['ok'=>false,'motivo'=>'Falta clave privada de pruebas.'];
        try{
            $response=$this->client(false)->get(self::BASE.'/debts/connection-check-'.\Illuminate\Support\Str::uuid());
            $code=$response->json('meta.code');
            return ['ok'=>$response->status()===404 && $response->json('meta.status')==='error','http'=>$response->status(),
                'codigo'=>is_string($code)&&preg_match('/^[a-zA-Z0-9_.-]{1,80}$/D',$code)?$code:null,
                'nota'=>'Solo consulta de un documento inexistente; no crea deuda ni confirma el simulador.'];
        }catch(\Throwable $e){return ['ok'=>false,'motivo'=>'No se pudo completar la consulta HTTPS de diagnóstico.'];}
    }
    public function read(OrdenSaas $order):?array {
        try{$response=$this->client()->get(self::BASE.'/debts/'.rawurlencode($order->id));}
        catch(ConnectionException $e){abort(503,'No se pudo consultar AdamsPay. Reintentá sin generar otra orden.');}
        if($response->status()===404)return null;
        abort_unless($response->successful() && $response->json('meta.status')==='success' && is_array($response->json('debt')),502,'AdamsPay no pudo confirmar el estado de la deuda.');
        return $response->json('debt');
    }
    public function create(OrdenSaas $order):array {
        // Reconcile first: a previous POST may have succeeded before a local timeout.
        $existing=$this->read($order);if($existing)return $existing;
        $payload=['debt'=>['docId'=>$order->id,'amount'=>['currency'=>$order->moneda,'value'=>$order->monto],
            'label'=>'PRUEBA: renovación SaaS por un mes',
            'validPeriod'=>['start'=>$order->created_at->copy()->utc()->toIso8601String(),'end'=>$order->expira_en->copy()->utc()->toIso8601String()]]];
        // The deployed staging API rejects the OpenAPI example value "false" for x-if-exists.
        // Omit this optional directive: never request an update of an existing debt.
        // The canonical GET above and order lock reconcile retries with the same document.
        try{$response=$this->client()->post(self::BASE.'/debts',$payload);}
        catch(ConnectionException $e){abort(503,'No se conoce el resultado de creación. Reintentá la misma orden para conciliarla.');}
        if($response->status()===409){$debt=$this->read($order);abort_unless($debt,502,'No se pudo recuperar la deuda existente.');return $debt;}
        abort_unless($response->status()===201 && $response->json('meta.status')==='success' && is_array($response->json('debt')),502,'AdamsPay rechazó la creación de la deuda de pruebas. Revisá moneda, servicio y configuración.');
        return $response->json('debt');
    }
    public function validateDebt(OrdenSaas $order,array $debt):void {
        // Actual staging amounts have six decimal places; compare all six, never round a mismatch away.
        $value=$debt['amount']['value']??null;
        abort_unless(($debt['docId']??null)===$order->id && ($debt['amount']['currency']??null)===$order->moneda
            && is_string($value) && preg_match('/^\d{1,12}(\.\d{1,6})?$/D',$value) && bccomp($value,$order->monto,6)===0,422,'La deuda de AdamsPay no coincide con esta orden. No se renovó la suscripción.');
        if(isset($debt['amount']['paid']) && ($debt['payStatus']['status']??null)==='paid'){
            $paid=$debt['amount']['paid'];abort_unless(is_string($paid) && preg_match('/^\d{1,12}(\.\d{1,6})?$/D',$paid) && bccomp($paid,$order->monto,6)===0,422,'El importe pagado no coincide.');
        }
    }
    public function payUrl(array $debt):string {
        $url=$debt['payUrl']??'';abort_unless(is_string($url),502,'URL de pago inválida.');$parts=parse_url($url);
        abort_unless(is_array($parts) && ($parts['scheme']??null)==='https' && ($parts['host']??null)==='staging.adamspay.com'
            && !isset($parts['user']) && !isset($parts['pass']) && (!isset($parts['port'])||$parts['port']===443)
            && str_starts_with($parts['path']??'','/pay/'),502,'La URL de pago no pertenece al entorno de pruebas autorizado.');
        return $url;
    }
    public function validWebhook(string $body,?string $hash,?string $app):bool {
        $secret=(string)config('services.adamspay.sandbox.app_secret');$expected=(string)config('services.adamspay.sandbox.app_id');
        return $secret!=='' && $app===$expected && is_string($hash) && preg_match('/^[a-f0-9]{32}$/D',$hash)
            && hash_equals(md5('adams'.$body.$secret),$hash);
    }
}
