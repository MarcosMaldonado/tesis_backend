<?php

namespace App\Http\Controllers;

use App\Models\BitacoraAuditoria;
use App\Services\AccessScope;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\DB;

class AuditoriaController extends Controller
{
    public function index(Request $request)
    {
        $entities = ['usuario','invitacion','incidencia','pago','proveedor','comunidad','suscripcion','unidad'];
        $filters = $request->validate([
            'entidad'=>['nullable',Rule::in($entities)], 'desde'=>'nullable|date_format:Y-m-d',
            'hasta'=>['nullable','date_format:Y-m-d',...($request->filled('desde') ? ['after_or_equal:desde'] : [])],'page'=>'nullable|integer|min:1',
        ]);
        $query = BitacoraAuditoria::with('usuario:id_usuario,nombre')->whereIn('entidad',$entities);
        if (!AccessScope::isSuper($request->user())) $query->where('comunidad_id',$request->user()->comunidad_id);
        if (!empty($filters['entidad'])) $query->where('entidad',$filters['entidad']);
        if (!empty($filters['desde'])) $query->whereDate('created_at','>=',$filters['desde']);
        if (!empty($filters['hasta'])) $query->whereDate('created_at','<=',$filters['hasta']);
        // Explicit allowlist: never expose raw snapshots, payloads, bank data, IP or user agent.
        $page = $query->orderByDesc('id_bitacora')->paginate(20);
        $lookups = [];
        foreach (['rol_id'=>['roles','id_rol','nombre'],'comunidad_id'=>['comunidades','id_comunidad','nombre'],
            'proveedor_id'=>['proveedores','id_proveedor','nombre_completo'],'plan_id'=>['planes','id_plan','nombre']] as $key=>[$table,$primary,$name]) {
            $ids = $page->getCollection()->flatMap(fn ($entry)=>[
                $entry->datos_anteriores[$key] ?? null,$entry->datos_nuevos[$key] ?? null,
            ])->filter(fn ($value)=>is_scalar($value) && is_numeric($value))->unique();
            $lookups[$key] = DB::table($table)->whereIn($primary,$ids)->pluck($name,$primary);
        }
        return $page->through(function ($entry) use ($lookups) {
            $before = $entry->datos_anteriores ?? [];
            $after = $entry->datos_nuevos ?? [];
            $changes = [];
            foreach (['activo'=>'Cuenta activa','rol_id'=>'Perfil','comunidad_id'=>'Edificio','departamento'=>'Unidad',
                'estado_actual'=>'Estado de incidencia','proveedor_id'=>'Proveedor asignado','estado_pago'=>'Estado de pago',
                'plan_id'=>'Plan SaaS','estado'=>'Estado de suscripción','fecha_fin'=>'Vencimiento de suscripción',
                'precio_mensual'=>'Tarifa mensual','moneda'=>'Moneda','activa'=>'Unidad activa'] as $key=>$label) {
                if (array_key_exists($key,$after) && ($before[$key] ?? null) !== $after[$key]) {
                    $format = fn ($value)=>$value !== null && isset($lookups[$key][$value]) ? $lookups[$key][$value].' (#'.$value.')' : $value;
                    $changes[] = ['campo'=>$label,'anterior'=>$format($before[$key] ?? null),'nuevo'=>$format($after[$key])];
                }
            }
            $actor = $entry->usuario?->nombre ?? 'Sistema / usuario no disponible';
            if ($entry->accion === 'acceso_rechazado') $actor = 'Acceso no autenticado';
            if (!$entry->usuario_id && $entry->accion === 'registro_invitacion') $actor = 'Autoregistro del vecino';
            return ['id'=>$entry->id_bitacora,'fecha'=>$entry->created_at,'actor'=>$actor,
                'accion'=>$entry->accion,'entidad'=>$entry->entidad,'entidad_id'=>$entry->entidad_id,
                'cambios'=>$changes,'comunidad_id'=>$entry->comunidad_id];
        });
    }
}
