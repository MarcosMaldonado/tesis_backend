<?php
namespace App\Http\Controllers;
use App\Models\{Comunidad,OrdenSaas};
use App\Services\{AccessScope,AdamsPaySandbox,AuditService,SaasPaymentProcessor,SubscriptionService as SaaS};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Str;

class SaasPaymentController extends Controller {
    public function __construct(private AdamsPaySandbox $adams,private SaasPaymentProcessor $processor){}
    public function index(Request $r,Comunidad $comunidad){
        AccessScope::community($r->user(),$comunidad->id_comunidad);$r->validate(['page'=>'nullable|integer|min:1']);
        return OrdenSaas::where('comunidad_id',$comunidad->id_comunidad)->orderByDesc('created_at')->paginate(10);
    }
    public function show(Request $r,OrdenSaas $orden){AccessScope::community($r->user(),$orden->comunidad_id);return $orden;}
    public function create(Request $r,Comunidad $comunidad,AuditService $audit){
        AccessScope::community($r->user(),$comunidad->id_comunidad,true);
        abort_unless($this->adams->configuration()['habilitado'],503,'La conexión con AdamsPay de pruebas todavía no está activada.');
        $data=$r->validate(['version'=>'required|integer|min:1','solicitud_id'=>'required|uuid','confirmar'=>'required|accepted',
            'moneda_confirmada'=>'required|in:USD,PYG','monto_confirmado'=>['required','string','regex:/^\d{1,12}(\.\d{1,2})?$/D'],
            'monto'=>'prohibited','moneda'=>'prohibited','plan_id'=>'prohibited']);
        $order=DB::transaction(function()use($r,$comunidad,$data,$audit){
            Comunidad::whereKey($comunidad->id_comunidad)->lockForUpdate()->firstOrFail();
            $prior=OrdenSaas::where('solicitud_id',$data['solicitud_id'])->first();
            if($prior){abort_unless((int)$prior->solicitante_id===$r->user()->id_usuario && (int)$prior->comunidad_id===$comunidad->id_comunidad
                && $prior->version_suscripcion===(int)$data['version'] && $prior->moneda===$data['moneda_confirmada']
                && bccomp($prior->monto,$data['monto_confirmado'],2)===0,409,'La solicitud ya fue utilizada con otros datos.');return $prior;}
            $s=SaaS::current($comunidad->id_comunidad);abort_unless($s && $s->estado==='activa',422,'Seleccioná un plan activo o vencido antes de renovar.');
            abort_unless($s->version===(int)$data['version'],409,'La suscripción cambió. Actualizá la pantalla.');
            $quote=$this->adams->quote($s);
            abort_unless($data['moneda_confirmada']===$quote['moneda'] && bccomp($data['monto_confirmado'],$quote['monto'],2)===0,409,'La cotización cambió. Actualizá y confirmá nuevamente el importe.');
            $open=OrdenSaas::where('clave_abierta','suscripcion:'.$s->id_suscripcion)->first();
            if($open){abort_unless($open->version_suscripcion===$s->version && $open->moneda===$quote['moneda'] && bccomp($open->monto,$quote['monto'],2)===0,409,'Hay una orden pendiente con otras condiciones. Consultá su estado antes de generar otra.');return $open;}
            $o=OrdenSaas::create([...$quote,'id'=>(string)Str::uuid(),'solicitud_id'=>$data['solicitud_id'],'clave_abierta'=>'suscripcion:'.$s->id_suscripcion,
                'comunidad_id'=>$comunidad->id_comunidad,'suscripcion_id'=>$s->id_suscripcion,'solicitante_id'=>$r->user()->id_usuario,
                'plan_id'=>$s->plan_id,'version_suscripcion'=>$s->version,'expira_en'=>now()->addHours(24)]);
            $audit->record($r,'saas_checkout','suscripcion',$s->id_suscripcion,null,['comunidad_id'=>$comunidad->id_comunidad,'orden_id'=>$o->id,'moneda'=>$o->moneda,'monto'=>$o->monto,'ambiente'=>'Pruebas']);return $o;
        });
        return $this->withOrderLock($order,function($order)use($r){
            if($order->renovado_en || in_array($order->estado,['cancelado','expirado','revision'],true))return $order;
            $debt=$this->adams->create($order);$this->adams->validateDebt($order,$debt);
            return $this->processor->apply($r,$order,$debt);
        });
    }
    private function withOrderLock(OrdenSaas $order,callable $callback){
        // Serializes remote creation with reconciliation of an absent debt; never holds a DB transaction over HTTP.
        try{return Cache::lock('saas-order:'.$order->id,90)->block(3,fn()=>$callback($order->fresh()));}
        catch(LockTimeoutException $e){abort(423,'La orden está siendo procesada. Esperá y consultá de nuevo sin crear otra.');}
    }
    public function discardAbsent(Request $r,OrdenSaas $orden,AuditService $audit){
        AccessScope::community($r->user(),$orden->comunidad_id,true);$r->validate(['confirmar'=>'required|accepted']);
        return $this->withOrderLock($orden,function($order)use($r,$audit){
            if($order->estado==='cancelado' && $order->incidencia==='Intento descartado: deuda inexistente en AdamsPay de pruebas.')return $order;
            abort_unless($order->estado==='creando' && !$order->url_pago && !$order->renovado_en && !$order->pagado_en,409,'Solo se puede descartar un intento sin deuda creada ni pago confirmado.');
            abort_unless($this->adams->read($order)===null,409,'La deuda existe en AdamsPay. Consultá su estado; no se puede descartar como inexistente.');
            return DB::transaction(function()use($r,$order,$audit){
                Comunidad::whereKey($order->comunidad_id)->lockForUpdate()->firstOrFail();
                $o=OrdenSaas::whereKey($order->id)->lockForUpdate()->firstOrFail();
                abort_unless($o->estado==='creando' && !$o->url_pago && !$o->renovado_en && !$o->pagado_en,409,'El estado de la orden cambió.');
                $o->update(['estado'=>'cancelado','clave_abierta'=>null,'incidencia'=>'Intento descartado: deuda inexistente en AdamsPay de pruebas.']);
                $audit->record($r,'saas_descartar_intento','suscripcion',$o->suscripcion_id,null,
                    ['comunidad_id'=>$o->comunidad_id,'orden_id'=>$o->id,'moneda'=>$o->moneda,'monto'=>$o->monto,'motivo'=>$o->incidencia]);
                return $o->refresh();
            });
        });
    }
    public function refresh(Request $r,OrdenSaas $orden){
        AccessScope::community($r->user(),$orden->comunidad_id,true);
        $debt=$this->adams->read($orden);abort_unless($debt,409,'La deuda aún no figura en AdamsPay. Reintentá la creación con la misma solicitud, no generes otro cobro.');
        return $this->processor->apply($r,$orden,$debt);
    }
    public function webhook(Request $r){
        $config=$this->adams->configuration();abort_unless($config['habilitado'] && $config['webhook_listo'],503);
        abort_if(strlen($r->getContent())>262144,413);
        abort_unless($this->adams->validWebhook($r->getContent(),$r->header('x-adams-notify-hash'),$r->header('x-adams-notify-app')),401);
        $data=$r->validate(['notify'=>'required|array','notify.id'=>'required|string|max:120','notify.type'=>'required|string|max:50',
            'notify.app'=>'required|string','notify.merchant'=>'required|string','notify.env'=>'required|string','notify.version'=>'required|integer|in:1']);
        $notify=$data['notify'];
        abort_unless($notify['app']===config('services.adamspay.sandbox.app_id') && $notify['merchant']===(string)config('services.adamspay.sandbox.merchant_id')
            && $notify['env']===config('services.adamspay.sandbox.environment'),401);
        if($notify['type']!=='debtStatus')return ['recibido'=>true,'ignorado'=>true];
        $r->validate(['debt.docId'=>'required|uuid']);$order=OrdenSaas::find($r->input('debt.docId'));
        if(!$order)return ['recibido'=>true,'ignorado'=>true];
        $fingerprint=hash('sha256',$r->getContent());$prior=DB::table('eventos_adams_saas')->where('evento_id',$notify['id'])->first();
        if($prior){abort_unless($prior->huella===$fingerprint && $prior->orden_id===$order->id,409);return ['recibido'=>true];}
        // Never trust a browser or webhook amount/status alone: read the canonical debt with our private API key.
        $debt=$this->adams->read($order);abort_unless($debt,503,'La deuda no pudo ser conciliada.');
        $this->processor->apply($r,$order,$debt,['id'=>$notify['id'],'huella'=>$fingerprint]);return ['recibido'=>true];
    }
}
