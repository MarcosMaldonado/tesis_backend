<?php

namespace App\Http\Controllers;

use App\Models\{ComprobantePago, Incidencia, Pago, User};
use App\Services\{AccessScope, AuditService};
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB, Storage};
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Throwable;

class ManualPaymentController extends Controller
{
    private const RELATIONS=['incidencia:id_incidencia,titulo','usuario:id_usuario,nombre,departamento',
        'comunidad:id_comunidad,nombre','verificador:id_usuario,nombre','comprobantes.registradoPor:id_usuario,nombre','comprobantes.revisor:id_usuario,nombre'];

    private function scoped(Request $request, Pago $payment, bool $write=false): void
    {
        abort_unless(AccessScope::payments($request->user())->whereKey($payment->id_pago)->exists(),403,'Pago fuera de tu alcance.');
        if ($write) AccessScope::community($request->user(),$payment->comunidad_id,true);
    }

    private function filtered(Request $request, bool $monthly)
    {
        $filters=$request->validate(['page'=>'nullable|integer|min:1','comunidad_id'=>'nullable|integer','vecino_id'=>'nullable|integer',
            'periodo'=>'nullable|date_format:Y-m','tipo'=>['nullable',Rule::in($monthly ? ['alquiler','expensa'] : ['presupuesto'])],
            'estado'=>['nullable',Rule::in(['pendiente','por_verificar','pagado','verificado','cancelado','expirado','todos'])]]);
        $query=AccessScope::payments($request->user());
        $monthly ? $query->whereIn('tipo',['alquiler','expensa']) : $query->where('tipo','presupuesto');
        if (!empty($filters['comunidad_id'])) { AccessScope::community($request->user(),(int)$filters['comunidad_id']);$query->where('comunidad_id',$filters['comunidad_id']); }
        if (!empty($filters['vecino_id'])) $query->where('usuario_id',$filters['vecino_id']);
        if (!empty($filters['periodo'])) $query->whereDate('periodo',$filters['periodo'].'-01');
        if (!empty($filters['tipo'])) $query->where('tipo',$filters['tipo']);
        return [$query,$filters];
    }

    public function index(Request $request)
    {
        $monthly=$request->routeIs('monthly.index');
        [$query,$filters]=$this->filtered($request,$monthly);
        $summary=['pendiente'=>bcadd((string)(clone $query)->where('estado_pago','pendiente')->sum('monto'),'0',2),
            'por_verificar'=>(clone $query)->where('estado_pago','pendiente')->whereHas('comprobantes',fn($q)=>$q->where('estado_revision','pendiente'))->count(),
            'pagado'=>bcadd((string)(clone $query)->where('estado_pago','pagado')->sum('monto'),'0',2),
            'verificados'=>(clone $query)->whereNotNull('verificado_en')->count()];
        $state=$filters['estado'] ?? 'todos';
        if ($state==='por_verificar') $query->where('estado_pago','pendiente')->whereHas('comprobantes',fn($q)=>$q->where('estado_revision','pendiente'));
        elseif ($state==='verificado') $query->whereNotNull('verificado_en');
        elseif ($state!=='todos') $query->where('estado_pago',$state);
        return ['resumen'=>$summary,'pagos'=>$query->with(self::RELATIONS)->orderByDesc('fecha_creacion')->orderByDesc('id_pago')->paginate(15)];
    }

    public function residents(Request $request)
    {
        AccessScope::manager($request->user());
        $data=$request->validate(['comunidad_id'=>'nullable|integer','buscar'=>'nullable|string|max:120','page'=>'nullable|integer|min:1','per_page'=>'nullable|integer|min:1|max:100']);
        $community=AccessScope::community($request->user(),$data['comunidad_id'] ?? $request->user()->comunidad_id,true);
        $query=User::where('comunidad_id',$community->id_comunidad)->where('activo',true)->whereHas('role',fn($q)=>$q->where('nombre','vecino'));
        if (!empty($data['buscar'])) $query->where(fn($q)=>$q->where('nombre','like','%'.$data['buscar'].'%')->orWhere('departamento','like','%'.$data['buscar'].'%'));
        return $query->orderBy('nombre')->select('id_usuario','nombre','departamento')->paginate($data['per_page'] ?? 100);
    }

    public function store(Request $request, AuditService $audit)
    {
        AccessScope::manager($request->user());
        $monthly=$request->routeIs('monthly.store');
        $data=$request->validate(['incidencia_id'=>($monthly?'prohibited':'required|integer|exists:incidencias,id_incidencia'),
            'comunidad_id'=>'nullable|integer','concepto'=>'required|string|max:180','monto'=>'required|numeric|min:1|max:999999999999.99',
            'pago_por_vecino'=>($monthly?'accepted':'required|boolean'),'vecino_id'=>'nullable|integer',
            'tipo'=>$monthly?['required',Rule::in(['alquiler','expensa'])]:'prohibited',
            'periodo'=>$monthly?'required|date_format:Y-m':'prohibited','vencimiento'=>'nullable|date_format:Y-m-d']);
        $incident=$monthly?null:Incidencia::findOrFail($data['incidencia_id']);
        if ($incident) AccessScope::incident($request->user(),$incident,true);
        $community=AccessScope::community($request->user(),$incident?->comunidad_id ?? $data['comunidad_id'] ?? $request->user()->comunidad_id,true);
        if ($monthly && !empty($data['vencimiento'])) abort_if($data['vencimiento'] < $data['periodo'].'-01',422,'El vencimiento no puede ser anterior al período.');
        return DB::transaction(function() use($request,$data,$monthly,$incident,$community,$audit) {
            // Serializes charge generation and duplicate-month checks within the building.
            \App\Models\Comunidad::whereKey($community->id_comunidad)->lockForUpdate()->firstOrFail();
            $resident=$request->boolean('pago_por_vecino');
            $payer=$request->user();
            if ($resident) {
                $payer=User::whereKey($data['vecino_id'] ?? 0)->where('comunidad_id',$community->id_comunidad)->where('activo',true)
                    ->whereHas('role',fn($q)=>$q->where('nombre','vecino'))->lockForUpdate()->first();
                abort_unless($payer,422,'Seleccioná un vecino habilitado del edificio.');
            } else abort_if(!empty($data['vecino_id']),422,'El vecino solo se selecciona si le corresponde el pago.');
            $key=$monthly ? $community->id_comunidad.':'.$payer->id_usuario.':'.$data['tipo'].':'.$data['periodo'] : null;
            abort_if($key && Pago::where('clave_periodica',$key)->exists(),409,'Ya existe este cargo para el vecino y período. No se duplicó la deuda.');
            $payment=Pago::create(['id_deuda_adams'=>'MANUAL-'.Str::uuid(),'doc_id'=>(string)Str::uuid(),'monto'=>$data['monto'],'moneda'=>'PYG',
                'estado_pago'=>'pendiente','tipo'=>$monthly?$data['tipo']:'presupuesto','origen'=>'manual','concepto'=>$data['concepto'],
                'pago_por_vecino'=>$resident,'usuario_id'=>$payer->id_usuario,'comunidad_id'=>$community->id_comunidad,
                'creador_id'=>$request->user()->id_usuario,'incidencia_id'=>$incident?->id_incidencia,
                'periodo'=>$monthly?$data['periodo'].'-01':null,'vencimiento'=>$data['vencimiento'] ?? null,
                'departamento'=>$resident?$payer->departamento:null,'clave_periodica'=>$key]);
            $audit->record($request,'crear_cargo','pago',$payment->id_pago,null,['tipo'=>$payment->tipo,'monto'=>$payment->monto,'usuario_id'=>$payer->id_usuario,'comunidad_id'=>$community->id_comunidad,'pago_por_vecino'=>$resident]);
            return response()->json($payment->load(self::RELATIONS),201);
        });
    }

    public function show(Request $request, Pago $pago)
    {
        $this->scoped($request,$pago);
        return $pago->load(self::RELATIONS);
    }

    public function assignPayer(Request $request, Pago $pago, AuditService $audit)
    {
        AccessScope::manager($request->user());$this->scoped($request,$pago,true);
        $data=$request->validate(['pago_por_vecino'=>'required|boolean','vecino_id'=>'nullable|integer']);
        return DB::transaction(function() use($request,$pago,$data,$audit) {
            $payment=Pago::whereKey($pago->id_pago)->lockForUpdate()->firstOrFail();$this->scoped($request,$payment,true);
            abort_unless($payment->tipo==='presupuesto' && $payment->estado_pago==='pendiente' && !$payment->comprobantes()->exists(),422,
                'El responsable solo puede cambiarse en presupuestos pendientes que todavía no tengan comprobantes.');
            $before=['usuario_id'=>$payment->usuario_id,'pago_por_vecino'=>$payment->pago_por_vecino,'comunidad_id'=>$payment->comunidad_id];
            $payer=$request->user();
            if ($request->boolean('pago_por_vecino')) {
                $payer=User::whereKey($data['vecino_id'] ?? 0)->where('comunidad_id',$payment->comunidad_id)->where('activo',true)
                    ->whereHas('role',fn($q)=>$q->where('nombre','vecino'))->lockForUpdate()->first();
                abort_unless($payer,422,'Seleccioná un vecino habilitado del edificio.');
            } else abort_if(!empty($data['vecino_id']),422,'No se selecciona vecino cuando paga la administración.');
            $payment->update(['usuario_id'=>$payer->id_usuario,'pago_por_vecino'=>$request->boolean('pago_por_vecino'),
                'departamento'=>$request->boolean('pago_por_vecino')?$payer->departamento:null]);
            $audit->record($request,'asignar_responsable_pago','pago',$payment->id_pago,$before,
                ['usuario_id'=>$payment->usuario_id,'pago_por_vecino'=>$payment->pago_por_vecino,'comunidad_id'=>$payment->comunidad_id]);
            return $payment->load(self::RELATIONS);
        });
    }

    public function register(Request $request, Pago $pago, AuditService $audit)
    {
        $this->scoped($request,$pago,true);
        $role=$request->user()->role?->nombre;
        abort_unless(in_array($role,['administrador','superadministrador'],true) || ($role==='vecino' && $pago->pago_por_vecino && $pago->usuario_id===$request->user()->id_usuario),403);
        $data=$request->validate(['solicitud_id'=>'required|uuid','fecha_declarada'=>'required|date_format:Y-m-d|before_or_equal:'.now('America/Asuncion')->toDateString(),
            'metodo'=>['required',Rule::in(['transferencia','deposito','efectivo','otro'])],
            'referencia'=>'nullable|string|max:120','observacion'=>'nullable|string|max:1000',
            'comprobante'=>'required|file|max:5120|mimes:jpg,jpeg,png,webp']);
        unset($data['comprobante']);
        $path=null;
        try {
            return DB::transaction(function() use($request,$pago,$data,$audit,&$path) {
                $payment=Pago::whereKey($pago->id_pago)->lockForUpdate()->firstOrFail();$this->scoped($request,$payment,true);
                $digest=hash_file('sha256',$request->file('comprobante')->getRealPath());
                $previous=ComprobantePago::where('solicitud_id',$data['solicitud_id'])->first();
                if ($previous) {
                    abort_unless($previous->pago_id===$payment->id_pago && $previous->registrado_por_id===$request->user()->id_usuario
                        && $previous->archivo_sha256===$digest && $previous->fecha_declarada->format('Y-m-d')===$data['fecha_declarada']
                        && $previous->metodo===$data['metodo'] && $previous->referencia===($data['referencia'] ?? null)
                        && $previous->observacion===($data['observacion'] ?? null),409,'La solicitud ya se usó con otros datos.');
                    return response()->json($payment->load(self::RELATIONS));
                }
                abort_unless($payment->estado_pago==='pendiente' && !$payment->verificado_en,422,'Este cargo ya no admite comprobantes.');
                abort_if($payment->comprobantes()->where('estado_revision','pendiente')->exists(),409,'Ya hay un comprobante pendiente de revisión.');
                abort_if($payment->comprobantes()->count()>=10,422,'Se alcanzó el límite de comprobantes. Contactá con la administración.');
                $file=$request->file('comprobante');$path=$file->store('comprobantes/'.$payment->id_pago,config('filesystems.default'));
                if (!$path) throw new \RuntimeException('No se pudo guardar el comprobante.');
                $receipt=ComprobantePago::create(['pago_id'=>$payment->id_pago,'registrado_por_id'=>$request->user()->id_usuario,
                    ...$data,'nombre_archivo'=>$file->getClientOriginalName(),'ruta'=>$path,'disco'=>config('filesystems.default'),'mime'=>$file->getMimeType(),'archivo_sha256'=>$digest]);
                $audit->record($request,'registrar_pago','pago',$payment->id_pago,null,['comprobante_id'=>$receipt->id,'comunidad_id'=>$payment->comunidad_id]);
                return response()->json($payment->load(self::RELATIONS),201);
            });
        } catch(Throwable $error) {
            if ($path) Storage::disk(config('filesystems.default'))->delete($path);
            throw $error;
        }
    }

    public function review(Request $request, ComprobantePago $comprobante, AuditService $audit)
    {
        AccessScope::manager($request->user());$payment=$comprobante->pago;$this->scoped($request,$payment,true);
        $data=$request->validate(['decision'=>['required',Rule::in(['verificar','rechazar'])],
            'motivo'=>'nullable|string|max:1000']);
        abort_if($data['decision']==='rechazar' && empty($data['motivo']),422,'Indicá el motivo del rechazo.');
        return DB::transaction(function() use($request,$comprobante,$payment,$data,$audit) {
            $locked=Pago::whereKey($payment->id_pago)->lockForUpdate()->firstOrFail();$this->scoped($request,$locked,true);
            $receipt=ComprobantePago::whereKey($comprobante->id)->lockForUpdate()->firstOrFail();
            $target=$data['decision']==='verificar'?'verificado':'rechazado';
            if ($receipt->estado_revision===$target) return $locked->load(self::RELATIONS);
            abort_unless($receipt->estado_revision==='pendiente' && $locked->estado_pago==='pendiente',409,'El pago o comprobante ya fue revisado.');
            $receipt->update(['estado_revision'=>$target,'revisor_id'=>$request->user()->id_usuario,'revisado_en'=>now(),'motivo_revision'=>$data['motivo'] ?? null]);
            if ($target==='verificado') $locked->update(['estado_pago'=>'pagado','fecha_pago'=>CarbonImmutable::parse($receipt->fecha_declarada->format('Y-m-d'),'America/Asuncion')->utc(),
                'verificado_por_id'=>$request->user()->id_usuario,'verificado_en'=>now()]);
            $audit->record($request,$target==='verificado'?'verificar_pago':'rechazar_comprobante','pago',$locked->id_pago,null,
                ['comprobante_id'=>$receipt->id,'estado_pago'=>$locked->estado_pago,'comunidad_id'=>$locked->comunidad_id]);
            return $locked->load(self::RELATIONS);
        });
    }

    public function verifyLegacy(Request $request, Pago $pago, AuditService $audit)
    {
        AccessScope::manager($request->user());$this->scoped($request,$pago,true);
        $data=$request->validate(['motivo'=>'required|string|min:5|max:1000']);
        return DB::transaction(function() use($request,$pago,$data,$audit) {
            $locked=Pago::whereKey($pago->id_pago)->lockForUpdate()->firstOrFail();
            abort_unless($locked->origen==='pasarela' && $locked->estado_pago==='pagado',422,'Solo se revisan aquí pagos históricos ya registrados como pagados.');
            if (!$locked->verificado_en) {
                $locked->update(['verificado_por_id'=>$request->user()->id_usuario,'verificado_en'=>now()]);
                $audit->record($request,'verificar_pago_historico','pago',$locked->id_pago,null,['motivo'=>$data['motivo'],'comunidad_id'=>$locked->comunidad_id]);
            }
            return $locked->load(self::RELATIONS);
        });
    }

    public function download(Request $request, ComprobantePago $comprobante)
    {
        $this->scoped($request,$comprobante->pago);
        return Storage::disk($comprobante->disco ?? config('filesystems.default'))->download($comprobante->ruta,$comprobante->nombre_archivo,
            ['Content-Type'=>$comprobante->mime,'X-Content-Type-Options'=>'nosniff','Cache-Control'=>'private, no-store']);
    }
}
