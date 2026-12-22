<?php
namespace App\Http\Controllers;
use App\Models\Plan;
use App\Services\{AccessScope,SubscriptionService};
use Illuminate\Http\Request;
class PlanController extends Controller {
    public function index(Request $request){
        $isSuper=AccessScope::isSuper($request->user());
        $query=Plan::where('catalogo_fijo',true)->where('activo',true)->orderBy('precio_mensual');
        if($isSuper)$query->withCount(['suscripciones as comunidades_contratadas'=>fn($q)=>$q->whereNotNull('gestion_comunidad_id')
            ->where('estado','activa')->whereDate('fecha_fin','>',SubscriptionService::today()->format('Y-m-d'))]);
        return $query->get()->map(function($plan)use($isSuper){
            $data=SubscriptionService::plan($plan);
            if($isSuper)$data['comunidades_contratadas']=(int)$plan->comunidades_contratadas;
            return $data;
        });
    }
}
