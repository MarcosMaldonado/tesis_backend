<?php
namespace App\Http\Controllers;
use App\Models\Plan;
use Illuminate\Http\Request;
class PlanController extends Controller { public function index(){return Plan::withCount('suscripciones')->get();} public function show(Plan $plan){return $plan->load('suscripciones.comunidad');} public function store(Request $r){return response()->json(Plan::create($this->data($r)),201);} public function update(Request $r,Plan $plan){$plan->update($this->data($r,true));return $plan;} public function destroy(Plan $plan){$plan->update(['activo'=>false]);return response()->noContent();} private function data(Request $r,bool $partial=false){$sometimes=$partial?'sometimes|':'';return $r->validate(['nombre'=>$sometimes.'required|string|max:80','descripcion'=>'nullable|string','precio_mensual'=>$sometimes.'required|numeric|min:0','limite_comunidades'=>$sometimes.'required|integer|min:1','limite_usuarios'=>$sometimes.'required|integer|min:1','activo'=>'sometimes|boolean']);} }
