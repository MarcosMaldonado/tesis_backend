<?php
namespace App\Http\Controllers;
use App\Models\Incidencia;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
class ReporteController extends Controller { public function mensual(Request $r){$month=$r->integer('mes',now()->month);$year=$r->integer('anio',now()->year);$items=Incidencia::with(['vecino','proveedor'])->where('comunidad_id',$r->user()->comunidad_id)->whereMonth('fecha_creacion',$month)->whereYear('fecha_creacion',$year)->get();return Pdf::loadView('reportes.mensual',compact('items','month','year'))->download("informe-{$year}-{$month}.pdf");} }
