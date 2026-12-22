<?php
namespace App\Http\Controllers;
use App\Models\{Comunidad,UnidadComunidad};
use App\Services\{AccessScope,AuditService,SubscriptionService as SaaS};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
class UnidadComunidadController extends Controller {
    public function index(Request $r,Comunidad $comunidad){
        AccessScope::community($r->user(),$comunidad->id_comunidad);$r->validate(['page'=>'nullable|integer|min:1']);
        return UnidadComunidad::where('comunidad_id',$comunidad->id_comunidad)->orderByDesc('activa')->orderBy('codigo')->paginate(20);
    }
    public function store(Request $r,Comunidad $comunidad,AuditService $audit){
        AccessScope::community($r->user(),$comunidad->id_comunidad,true);$data=$r->validate(['codigo'=>'required|string|max:80']);
        $code=mb_strtoupper(preg_replace('/\s+/u',' ',trim($data['codigo'])));abort_if($code==='',422,'Ingresá una unidad.');
        return DB::transaction(function()use($r,$comunidad,$code,$audit){
            Comunidad::whereKey($comunidad->id_comunidad)->lockForUpdate()->firstOrFail();$this->capacity($comunidad);
            abort_if(UnidadComunidad::where('comunidad_id',$comunidad->id_comunidad)->where('codigo',$code)->exists(),409,'La unidad ya existe; reactivala si está inactiva.');
            $unit=UnidadComunidad::create(['comunidad_id'=>$comunidad->id_comunidad,'codigo'=>$code]);
            $audit->record($r,'crear','unidad',$unit->id,null,$unit->toArray());return response()->json($unit,201);
        });
    }
    public function update(Request $r,Comunidad $comunidad,UnidadComunidad $unidad,AuditService $audit){
        AccessScope::community($r->user(),$comunidad->id_comunidad,true);abort_unless((int)$unidad->comunidad_id===$comunidad->id_comunidad,404);
        $data=$r->validate(['activa'=>'required|boolean']);
        return DB::transaction(function()use($r,$comunidad,$unidad,$data,$audit){
            Comunidad::whereKey($comunidad->id_comunidad)->lockForUpdate()->firstOrFail();$unit=UnidadComunidad::whereKey($unidad->id)->lockForUpdate()->firstOrFail();
            if($data['activa'] && !$unit->activa)$this->capacity($comunidad);
            $before=$unit->toArray();$unit->update($data);$audit->record($r,'actualizar','unidad',$unit->id,$before,$unit->toArray());return $unit;
        });
    }
    private function capacity(Comunidad $c): void {
        SaaS::assertCanCreate($c->id_comunidad);$s=SaaS::current($c->id_comunidad);$limit=$s?->plan?->limite_unidades;
        abort_if($limit!==null && SaaS::units($c->id_comunidad)>=$limit,422,'Se alcanzó el límite de unidades. Cambiá a un plan con mayor capacidad.');
    }
}
