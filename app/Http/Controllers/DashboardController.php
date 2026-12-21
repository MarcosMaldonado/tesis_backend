<?php

namespace App\Http\Controllers;

use App\Services\AccessScope;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    public function __invoke(Request $r)
    {
        $query = AccessScope::incidents($r->user());
        $total = (clone $query)->count();
        $resolved = (clone $query)->whereIn('estado_actual',['resuelto','cerrado'])->count();
        $duration = match (DB::connection()->getDriverName()) {
            'sqlite' => '(julianday(fecha_resolucion)-julianday(fecha_creacion))*24',
            'pgsql' => 'EXTRACT(EPOCH FROM (fecha_resolucion-fecha_creacion))/3600.0',
            default => 'TIMESTAMPDIFF(SECOND,fecha_creacion,fecha_resolucion)/3600.0',
        };
        $average = (clone $query)->whereNotNull('fecha_resolucion')->selectRaw("AVG({$duration}) promedio")->value('promedio');
        $payments = AccessScope::payments($r->user());
        return [
            'total'=>$total, 'abiertas'=>$total-$resolved, 'resueltas'=>$resolved,
            'tiempo_promedio_horas'=>$average === null ? null : round((float) $average,1),
            'por_estado'=>(clone $query)->select('estado_actual',DB::raw('count(*) total'))->groupBy('estado_actual')->get(),
            'por_prioridad'=>(clone $query)->select('prioridad',DB::raw('count(*) total'))->groupBy('prioridad')->get(),
            'monto_pagado'=>(clone $payments)->where('estado_pago','pagado')->sum('monto'),
            'monto_pendiente'=>(clone $payments)->where('estado_pago','pendiente')->sum('monto'),
        ];
    }
}
