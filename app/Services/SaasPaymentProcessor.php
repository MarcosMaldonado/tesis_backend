<?php
namespace App\Services;
use App\Models\{Comunidad,MovimientoSuscripcion,OrdenSaas,Suscripcion};
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class SaasPaymentProcessor {
    public function __construct(private AdamsPaySandbox $adams,private AuditService $audit){}
    public function apply(Request $request,OrdenSaas $order,array $debt,?array $event=null):OrdenSaas {
        $this->adams->validateDebt($order,$debt);
        $pay=$debt['payStatus']['status']??null;$state=$debt['objStatus']['status']??null;
        abort_unless(in_array($pay,['paid','pending'],true) && is_string($state),502,'Estado de deuda no reconocido.');
        return DB::transaction(function()use($request,$order,$debt,$event,$pay,$state){
            Comunidad::whereKey($order->comunidad_id)->lockForUpdate()->firstOrFail();
            $o=OrdenSaas::whereKey($order->id)->lockForUpdate()->firstOrFail();
            if($event){
                $prior=DB::table('eventos_adams_saas')->where('evento_id',$event['id'])->first();
                if($prior){abort_unless($prior->orden_id===$o->id && $prior->huella===$event['huella'],409,'El evento no coincide con el registro anterior.');return $o;}
                DB::table('eventos_adams_saas')->insert(['evento_id'=>$event['id'],'orden_id'=>$o->id,'huella'=>$event['huella'],'created_at'=>now(),'updated_at'=>now()]);
            }
            if($o->renovado_en){
                // A reversal must not silently remove time already granted to the community.
                if(($pay!=='paid' || !in_array($state,['active','success'],true)) && $o->estado!=='revision'){
                    $o->update(['estado'=>'revision','incidencia'=>'Reversión/cambio de estado posterior a renovación; requiere revisión.']);
                    $this->audit->record($request,'saas_pago_revision','suscripcion',$o->suscripcion_id,null,['comunidad_id'=>$o->comunidad_id,'orden_id'=>$o->id,'estado'=>'revision']);
                }
                return $o->refresh();
            }
            if($pay!=='paid'){
                $terminal=in_array($state,['expired','canceled','deleted','reversed'],true);
                $o->update(['estado'=>$terminal?($state==='expired'?'expirado':'cancelado'):'pendiente',
                    'clave_abierta'=>$terminal?null:$o->clave_abierta,'url_pago'=>$this->adams->payUrl($debt)]);
                return $o->refresh();
            }
            $s=Suscripcion::whereKey($o->suscripcion_id)->lockForUpdate()->firstOrFail();
            $o->pagado_en??=now();
            if(!in_array($state,['active','success'],true) || $s->estado!=='activa' || (int)$s->plan_id!==(int)$o->plan_id
                || $s->version!==$o->version_suscripcion || !$s->comunidad?->activa){
                $o->fill(['estado'=>'revision','clave_abierta'=>null,'incidencia'=>'Pago confirmado en pruebas, pero cambió la suscripción o su comunidad.']);$o->save();
                $this->audit->record($request,'saas_pago_revision','suscripcion',$s->id_suscripcion,null,['comunidad_id'=>$o->comunidad_id,'orden_id'=>$o->id,'estado'=>'revision']);return $o->refresh();
            }
            $before=SubscriptionService::view($s);$today=SubscriptionService::today();
            $end=CarbonImmutable::parse($s->fecha_fin->format('Y-m-d'),'America/Asuncion');
            $s->fecha_fin=($end->greaterThan($today)?$end:$today)->addMonthNoOverflow()->format('Y-m-d');$s->version++;$s->save();$s->unsetRelations();
            $after=SubscriptionService::view($s);
            $o->fill(['estado'=>'pagado','clave_abierta'=>null,'renovado_en'=>now(),'vencimiento_anterior'=>$before['fecha_fin'],
                'vencimiento_nuevo'=>$after['fecha_fin'],'url_pago'=>$this->adams->payUrl($debt),'incidencia'=>null]);$o->save();
            $fields=array_flip(['plan','fecha_inicio','fecha_fin','estado','precio_mensual','moneda','version']);
            MovimientoSuscripcion::create(['suscripcion_id'=>$s->id_suscripcion,'comunidad_id'=>$o->comunidad_id,'actor_id'=>$o->solicitante_id,
                'solicitud_id'=>(string)Str::uuid(),'huella_solicitud'=>hash('sha256','adams-sandbox-'.$o->id),'accion'=>'renovar_adams_pruebas',
                'detalle'=>['antes'=>array_intersect_key($before,$fields),'despues'=>array_intersect_key($after,$fields),'orden_id'=>$o->id,'ambiente'=>'Pruebas']]);
            $this->audit->record($request,'saas_renovar_adams_pruebas','suscripcion',$s->id_suscripcion,
                [...$before,'comunidad_id'=>$o->comunidad_id],[...$after,'comunidad_id'=>$o->comunidad_id,'orden_id'=>$o->id,'ambiente'=>'Pruebas']);
            return $o->refresh();
        });
    }
}
