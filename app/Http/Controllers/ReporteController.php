<?php

namespace App\Http\Controllers;

use App\Services\{AccessScope, AuditService, IncidentWorkflow};
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ReporteController extends Controller
{
    private function report(Request $request): array
    {
        $filters = $request->validate([
            'mes'=>['nullable',Rule::when($request->input('mes') !== 'todos',['integer','between:1,12'])],
            'anio'=>'nullable|integer|between:2000,2100',
            'comunidad_id'=>'nullable|integer','estado'=>['nullable',Rule::in(IncidentWorkflow::STATES)],
            'prioridad'=>['nullable',Rule::in(['baja','media','alta','urgente'])],'page'=>'nullable|integer|min:1',
        ]);
        $zone = 'America/Asuncion';
        $month = ($filters['mes'] ?? null) === 'todos' ? null : (int) ($filters['mes'] ?? now($zone)->month);
        $year = (int) ($filters['anio'] ?? now($zone)->year);
        $start = CarbonImmutable::create($year,$month ?? 1,1,0,0,0,$zone);
        $end = $month === null ? $start->addYear() : $start->addMonth();
        $community = null;
        if (!empty($filters['comunidad_id'])) $community = AccessScope::community($request->user(),(int) $filters['comunidad_id']);
        elseif (!AccessScope::isSuper($request->user())) $community = $request->user()->comunidad;
        $query = AccessScope::incidents($request->user())
            ->where('fecha_creacion','>=',$start->utc())->where('fecha_creacion','<',$end->utc());
        if ($community) $query->where('comunidad_id',$community->id_comunidad);
        if (!empty($filters['estado'])) $query->where('estado_actual',$filters['estado']);
        if (!empty($filters['prioridad'])) $query->where('prioridad',$filters['prioridad']);
        $total = (clone $query)->count();
        $resolved = (clone $query)->whereIn('estado_actual',['resuelto','cerrado'])->count();
        $duration = match (DB::connection()->getDriverName()) {
            'sqlite'=>'(julianday(fecha_resolucion)-julianday(fecha_creacion))*24',
            'pgsql'=>'EXTRACT(EPOCH FROM (fecha_resolucion-fecha_creacion))/3600.0',
            default=>'TIMESTAMPDIFF(SECOND,fecha_creacion,fecha_resolucion)/3600.0',
        };
        $average = (clone $query)->whereNotNull('fecha_resolucion')->selectRaw("AVG({$duration}) promedio")->value('promedio');
        $payments = AccessScope::payments($request->user())->whereIn('incidencia_id',(clone $query)->select('id_incidencia'));
        $summary = [
            'total'=>$total,'resueltas'=>$resolved,'abiertas'=>$total-$resolved,
            'tiempo_promedio_horas'=>$average === null ? null : round((float) $average,1),
            'por_estado'=>(clone $query)->select('estado_actual',DB::raw('count(*) total'))->groupBy('estado_actual')->get(),
            'por_prioridad'=>(clone $query)->select('prioridad',DB::raw('count(*) total'))->groupBy('prioridad')->get(),
            'monto_pagado'=>(string) (clone $payments)->where('estado_pago','pagado')->sum('monto'),
            'monto_pendiente'=>(string) (clone $payments)->where('estado_pago','pendiente')->sum('monto'),
        ];
        return [$query,['periodo'=>['mes'=>$month,'anio'=>$year,'zona_horaria'=>$zone],
            'comunidad'=>$community?->only(['id_comunidad','nombre']) ?? ['id_comunidad'=>null,'nombre'=>'Todas las comunidades autorizadas'],
            'filtros'=>['estado'=>$filters['estado'] ?? null,'prioridad'=>$filters['prioridad'] ?? null],
            'resumen'=>$summary,'generado_en'=>now()->toIso8601String()]];
    }

    private function details($query)
    {
        return $query->with(['comunidad:id_comunidad,nombre','vecino:id_usuario,nombre',
            'proveedor'=>fn ($q)=>$q->withTrashed()->select('id_proveedor','nombre_completo')])
            ->orderBy('fecha_creacion')->orderBy('id_incidencia');
    }

    public function resumen(Request $request)
    {
        [$query,$report] = $this->report($request);
        return [...$report,'incidencias'=>$this->details($query)->paginate(20)];
    }

    public function mensual(Request $request, AuditService $audit)
    {
        [$query,$report] = $this->report($request);
        abort_if($report['resumen']['total'] > 2000,422,'El PDF admite hasta 2000 incidencias. Acotá los filtros.');
        $items = $this->details($query)->get();
        $response = Pdf::loadView('reportes.mensual',['report'=>$report,'items'=>$items])
            ->setPaper('a4','landscape')->download('informe-'.$report['periodo']['anio'].'-'.($report['periodo']['mes'] === null ? 'todos-los-meses' : str_pad($report['periodo']['mes'],2,'0',STR_PAD_LEFT)).'.pdf');
        $audit->record($request,'descargar_informe','comunidad',$report['comunidad']['id_comunidad'],null,[
            'comunidad_id'=>$report['comunidad']['id_comunidad'],'periodo'=>$report['periodo'],'cantidad'=>$items->count(),
        ]);
        return $response;
    }
}
