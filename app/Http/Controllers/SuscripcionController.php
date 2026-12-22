<?php
namespace App\Http\Controllers;
use App\Models\{Comunidad,MovimientoSuscripcion,Plan,Suscripcion};
use App\Services\{AccessScope,AuditService,SubscriptionService as SaaS};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class SuscripcionController extends Controller {
    public function index(Request $request) {
        abort_unless(AccessScope::isSuper($request->user()),403);
        $f=$request->validate(['page'=>'nullable|integer|min:1','comunidad_id'=>'nullable|integer','plan_id'=>'nullable|integer',
            'estado'=>['nullable',Rule::in(['activa','vencida','suspendida','cancelada'])]]);
        $q=Suscripcion::whereNotNull('gestion_comunidad_id')->with(['plan','comunidad:id_comunidad,nombre,activa','contratante:id_usuario,nombre,email']);
        foreach (['comunidad_id','plan_id'] as $key) if(!empty($f[$key]))$q->where($key,$f[$key]);
        if(!empty($f['estado'])) {
            if($f['estado']==='vencida')$q->where('estado','activa')->whereDate('fecha_fin','<=',SaaS::today()->format('Y-m-d'));
            elseif($f['estado']==='activa')$q->where('estado','activa')->whereDate('fecha_fin','>',SaaS::today()->format('Y-m-d'));
            else $q->where('estado',$f['estado']);
        }
        return $q->orderByDesc('id_suscripcion')->paginate(20)->through(fn($s)=>SaaS::view($s));
    }
    public function show(Request $r,Comunidad $comunidad) {
        AccessScope::community($r->user(),$comunidad->id_comunidad);$s=SaaS::current($comunidad->id_comunidad);
        $gateway=app(\App\Services\AdamsPaySandbox::class);$payment=$gateway->configuration();
        if($s && $payment['listo'])$payment['cotizacion']=$gateway->quote($s);
        return ['comunidad'=>$comunidad->only(['id_comunidad','nombre','activa']),'suscripcion'=>$s?SaaS::view($s):null,'pago_renovacion'=>$payment,
            'uso'=>SaaS::usage($comunidad->id_comunidad,$s?->plan),'modo_demo'=>$s===null];
    }
    public function history(Request $r,Comunidad $comunidad) {
        AccessScope::community($r->user(),$comunidad->id_comunidad);$r->validate(['page'=>'nullable|integer|min:1']);
        return MovimientoSuscripcion::where('comunidad_id',$comunidad->id_comunidad)->with('actor:id_usuario,nombre')->orderByDesc('id')->paginate(15);
    }
    public function update(Request $r,Comunidad $comunidad,AuditService $audit) {
        AccessScope::community($r->user(),$comunidad->id_comunidad,true);
        $data=$r->validate(['accion'=>['required',Rule::in(['contratar','cambiar_plan','renovar','cancelar','suspender','reactivar'])],
            'plan_id'=>'nullable|integer','version'=>'present|nullable|integer|min:1','solicitud_id'=>'required|uuid','confirmar'=>'required|accepted']);
        abort_if($data['accion']==='renovar' && config('services.adamspay.sandbox.enabled'),422,'La renovación se confirma mediante AdamsPay de pruebas; usá Crear pago de renovación.');
        if(in_array($data['accion'],['suspender','reactivar'],true))abort_unless(AccessScope::isSuper($r->user()),403);
        $fingerprint=hash('sha256',json_encode([$data['accion'],(int)($data['plan_id']??0),$data['version']]));
        return DB::transaction(function()use($r,$comunidad,$data,$fingerprint,$audit){
            Comunidad::whereKey($comunidad->id_comunidad)->lockForUpdate()->firstOrFail();AccessScope::community($r->user(),$comunidad->id_comunidad,true);
            $prior=MovimientoSuscripcion::where('solicitud_id',$data['solicitud_id'])->first();
            if($prior){abort_unless((int)$prior->actor_id===$r->user()->id_usuario && (int)$prior->comunidad_id===$comunidad->id_comunidad && $prior->huella_solicitud===$fingerprint,409,'La solicitud ya fue utilizada con otros datos.');return SaaS::view(SaaS::current($comunidad->id_comunidad));}
            $s=SaaS::current($comunidad->id_comunidad);$before=$s?SaaS::view($s):null;
            abort_unless(($s?->version)===$data['version'],409,'La suscripción cambió. Actualizá la pantalla antes de continuar.');
            $action=$data['accion'];$today=SaaS::today();
            if(in_array($action,['contratar','cambiar_plan'],true)){
                $plan=Plan::whereKey($data['plan_id']??0)->where('catalogo_fijo',true)->where('activo',true)->firstOrFail();
                abort_if($plan->limite_unidades!==null && SaaS::units($comunidad->id_comunidad)>$plan->limite_unidades,422,'El edificio supera el límite de unidades de ese plan. No se eliminó ninguna unidad.');
                if($action==='contratar'){
                    abort_if($s && $s->estado!=='cancelada',409,'Ya existe una suscripción. Usá Cambiar plan o Renovar.');
                    $s??=new Suscripcion(['comunidad_id'=>$comunidad->id_comunidad,'gestion_comunidad_id'=>$comunidad->id_comunidad]);
                    $s->fill(['fecha_inicio'=>$today->format('Y-m-d'),'fecha_fin'=>$today->addMonthNoOverflow()->format('Y-m-d'),'estado'=>'activa','contratado_por_id'=>$r->user()->id_usuario]);
                }else{
                    abort_unless($s && SaaS::status($s)==='activa',422,'Renová o activá la suscripción antes de cambiar de plan.');
                    abort_if((int)$s->plan_id===$plan->id_plan,409,'Este ya es el plan actual.');
                }
                $s->fill(['plan_id'=>$plan->id_plan,'precio_acordado'=>$plan->precio_mensual,'moneda'=>'USD']);
            }else{
                abort_unless($s,422,'Primero seleccioná un plan.');
                if($action==='renovar'){
                    abort_if(in_array($s->estado,['cancelada','suspendida'],true),422,'La suscripción está cancelada o suspendida.');
                    abort_if(isset($data['plan_id']) && (int)$data['plan_id']!==(int)$s->plan_id,422,'La renovación conserva el plan actual.');
                    $end=\Carbon\CarbonImmutable::parse($s->fecha_fin->format('Y-m-d'),'America/Asuncion');
                    $s->fecha_fin=($end->greaterThan($today)?$end:$today)->addMonthNoOverflow()->format('Y-m-d');$s->estado='activa';
                }elseif($action==='reactivar'){
                    abort_unless($s->estado==='suspendida' && $s->fecha_fin->format('Y-m-d')>$today->format('Y-m-d'),422,'Solo se reactiva una suspensión dentro del período vigente.');$s->estado='activa';
                }elseif($action==='suspender'){
                    abort_unless($s->estado==='activa',422,'Solo se suspende una suscripción activa.');$s->estado='suspendida';
                }else{abort_if($s->estado==='cancelada',409,'La suscripción ya fue cancelada.');$s->estado='cancelada';}
            }
            $s->version=($before['version']??0)+1;$s->save();$s->unsetRelations();$after=SaaS::view($s);
            $fields=array_flip(['plan','fecha_inicio','fecha_fin','estado','precio_mensual','moneda','version']);
            MovimientoSuscripcion::create(['suscripcion_id'=>$s->id_suscripcion,'comunidad_id'=>$comunidad->id_comunidad,
                'actor_id'=>$r->user()->id_usuario,'solicitud_id'=>$data['solicitud_id'],'huella_solicitud'=>$fingerprint,'accion'=>$action,
                'detalle'=>['antes'=>$before?array_intersect_key($before,$fields):null,'despues'=>array_intersect_key($after,$fields)]]);
            $audit->record($r,'saas_'.$action,'suscripcion',$s->id_suscripcion,
                $before?[...$before,'plan_id'=>$before['plan']['id_plan'],'comunidad_id'=>$comunidad->id_comunidad]:null,
                [...$after,'plan_id'=>$after['plan']['id_plan'],'comunidad_id'=>$comunidad->id_comunidad]);
            return $after;
        });
    }
}
