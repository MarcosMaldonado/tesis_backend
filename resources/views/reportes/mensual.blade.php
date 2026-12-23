<!doctype html>
<html lang="es"><head><meta charset="utf-8"><style>
@page { margin: 25px; } body{font-family:DejaVu Sans,sans-serif;color:#203b35;font-size:10px}
h1{font-size:21px;color:#17695e;margin-bottom:5px}h2{font-size:13px;margin-top:20px}
p{line-height:1.5}.muted{color:#687d75}.summary{width:100%;margin:16px 0;border-collapse:collapse}
.summary td{background:#edf6f2;padding:12px;width:25%;border:3px solid white}.summary strong{font-size:19px;display:block}
table.details{width:100%;border-collapse:collapse}thead{display:table-header-group}tr{page-break-inside:avoid}
.details th,.details td{border:1px solid #dce7e2;padding:7px;text-align:left;vertical-align:top}.details th{background:#edf6f2}
.small{font-size:9px}.footer{margin-top:20px;font-size:9px;border-top:1px solid #dce7e2;padding-top:8px}
</style></head><body>
@php
$labels=['pendiente'=>'Pendiente','asignado'=>'Asignado','en_proceso'=>'En proceso','requiere_repuesto'=>'Requiere repuesto','resuelto'=>'Resuelto','cerrado'=>'Cerrado','baja'=>'Baja','media'=>'Media','alta'=>'Alta','urgente'=>'Urgente'];
$summary=$report['resumen']; $period=$report['periodo'];
@endphp
<h1>{{ config('app.name') }}</h1><h2>{{ $period['mes'] === null ? 'Informe anual · Todos los meses de '.$period['anio'] : 'Informe mensual · '.str_pad($period['mes'],2,'0',STR_PAD_LEFT).'/'.$period['anio'] }}</h2>
<p>{{ $report['comunidad']['nombre'] }}<br><span class="muted">Estado: {{ $labels[$report['filtros']['estado']] ?? 'Todos' }} · Prioridad: {{ $labels[$report['filtros']['prioridad']] ?? 'Todas' }} · Zona horaria: {{ $period['zona_horaria'] }}</span></p>
<table class="summary"><tr><td>Reportadas en el período<strong>{{ $summary['total'] }}</strong></td><td>Abiertas actualmente<strong>{{ $summary['abiertas'] }}</strong></td><td>Resueltas / cerradas<strong>{{ $summary['resueltas'] }}</strong></td><td>Promedio de resolución<strong>{{ $summary['tiempo_promedio_horas'] === null ? 'Sin datos' : $summary['tiempo_promedio_horas'].' h' }}</strong></td></tr></table>
<p><strong>Estados:</strong> @foreach($summary['por_estado'] as $row){{ $labels[$row->estado_actual] ?? $row->estado_actual }}: {{ $row->total }}{{ !$loop->last ? ' · ' : '' }}@endforeach<br>
<strong>Prioridades:</strong> @foreach($summary['por_prioridad'] as $row){{ $labels[$row->prioridad] ?? $row->prioridad }}: {{ $row->total }}{{ !$loop->last ? ' · ' : '' }}@endforeach</p>
<p><strong>Pagos asociados:</strong> confirmados Gs. {{ number_format((float)$summary['monto_pagado'],0,',','.') }} · pendientes Gs. {{ number_format((float)$summary['monto_pendiente'],0,',','.') }}.<br><span class="muted small">Pagos asociados a las incidencias creadas en el período y filtros elegidos, con su estado actual. No representa caja mensual ni una liquidación bancaria. El promedio considera reportes con fecha de resolución registrada.</span></p>
<h2>Detalle de incidencias</h2>
<table class="details"><thead><tr><th># / reporte</th><th>Edificio</th><th>Reportante</th><th>Estado / prioridad</th><th>Proveedor</th><th>Creación / resolución</th></tr></thead><tbody>
@forelse($items as $item)<tr><td><strong>#{{ $item->id_incidencia }} · {{ $item->titulo }}</strong></td><td>{{ $item->comunidad?->nombre }}</td><td>{{ $item->vecino?->nombre ?? 'No disponible' }}</td><td>{{ $labels[$item->estado_actual] ?? $item->estado_actual }}<br>{{ $labels[$item->prioridad] ?? $item->prioridad }}</td><td>{{ $item->proveedor?->nombre_completo ?? 'Sin asignar' }}</td><td>{{ $item->fecha_creacion->timezone($period['zona_horaria'])->format('d/m/Y H:i') }}<br>{{ $item->fecha_resolucion?->timezone($period['zona_horaria'])->format('d/m/Y H:i') ?? 'Sin resolución' }}</td></tr>
@empty<tr><td colspan="6">Sin incidencias para el período y filtros seleccionados.</td></tr>@endforelse
</tbody></table><p class="footer">Generado el {{ \Carbon\Carbon::parse($report['generado_en'])->timezone($period['zona_horaria'])->format('d/m/Y H:i') }}. Incluye incidencias creadas en el período seleccionado, con su estado al generar el informe. Uso administrativo autorizado.</p>
</body></html>
