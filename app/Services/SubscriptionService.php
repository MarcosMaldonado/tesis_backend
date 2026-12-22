<?php
namespace App\Services;
use App\Models\{Plan,Suscripcion,UnidadComunidad};
use Carbon\CarbonImmutable;
class SubscriptionService {
    public static function today(): CarbonImmutable {return CarbonImmutable::now('America/Asuncion')->startOfDay();}
    public static function current(int $community): ?Suscripcion {return Suscripcion::where('gestion_comunidad_id',$community)->first();}
    public static function units(int $community): int {return UnidadComunidad::where('comunidad_id',$community)->where('activa',true)->count();}
    public static function status(Suscripcion $s): string {
        if ($s->estado!=='activa') return $s->estado;
        return !$s->fecha_fin || $s->fecha_fin->format('Y-m-d')<=self::today()->format('Y-m-d') ? 'vencida' : 'activa';
    }
    public static function assertCanCreate(int $community): void {
        $s=self::current($community);
        if ($s) abort_unless(self::status($s)==='activa',422,'La suscripción no está vigente. Renovala o consultá con la administración de la plataforma.');
    }
    public static function usage(int $community, ?Plan $plan): array {
        $used=self::units($community);$limit=$plan?->limite_unidades;
        return ['registradas'=>$used,'limite'=>$limit,'disponibles'=>$limit===null?null:max(0,$limit-$used),
            'porcentaje_usado'=>$limit ? round($used/$limit*100,1):null,'porcentaje_disponible'=>$limit ? round(max(0,$limit-$used)/$limit*100,1):null,
            'sin_tope'=>(bool)($plan && $limit===null),'excedido'=>$limit!==null && $used>$limit];
    }
    public static function plan(Plan $p): array {return [...$p->only(['id_plan','codigo','nombre','descripcion','precio_mensual','moneda','unidades_desde','limite_unidades','activo']),
        'referencia_pyg'=>$p->moneda==='USD'?SaasPriceReference::forUsd($p->precio_mensual):null];}
    public static function view(Suscripcion $s): array {
        $s->loadMissing(['plan','comunidad:id_comunidad,nombre,activa','contratante:id_usuario,nombre,email']);
        return ['id_suscripcion'=>$s->id_suscripcion,'comunidad'=>$s->comunidad,'plan'=>self::plan($s->plan),'contratante'=>$s->contratante,
            'fecha_inicio'=>$s->fecha_inicio->format('Y-m-d'),'fecha_fin'=>$s->fecha_fin?->format('Y-m-d'),'estado'=>self::status($s),'version'=>$s->version,
            'precio_mensual'=>$s->precio_acordado,'moneda'=>$s->moneda,
            'referencia_pyg'=>$s->moneda==='USD'?SaasPriceReference::forUsd($s->precio_acordado):null,
            'uso'=>self::usage($s->comunidad_id,$s->plan),'renovacion_automatica'=>false];
    }
}
