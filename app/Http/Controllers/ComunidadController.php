<?php

namespace App\Http\Controllers;

use App\Models\Comunidad;
use App\Services\{AccessScope, AuditService, SubscriptionService};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ComunidadController extends Controller
{
    public function index(Request $r)
    {
        $filters = $r->validate(['buscar'=>'nullable|string|max:120','estado'=>['nullable',Rule::in(['activos','inactivos','todos'])],
            'page'=>'nullable|integer|min:1','per_page'=>'nullable|integer|min:1|max:100']);
        $query = Comunidad::with('suscripcionSaas.plan')->withCount(['usuarios','incidencias'])->when(!AccessScope::isSuper($r->user()),fn ($q) => $q->whereKey($r->user()->comunidad_id));
        if (!empty($filters['buscar'])) $query->where(fn ($q)=>$q->where('nombre','like','%'.$filters['buscar'].'%')->orWhere('ciudad','like','%'.$filters['buscar'].'%')->orWhere('direccion','like','%'.$filters['buscar'].'%'));
        if (($filters['estado'] ?? 'todos') !== 'todos') $query->where('activa',$filters['estado'] === 'activos');
        return $query->orderBy('nombre')->orderBy('id_comunidad')->paginate($filters['per_page'] ?? 20)->through(fn($community)=>$this->present($community));
    }
    public function show(Request $r, Comunidad $comunidad)
    {
        AccessScope::community($r->user(),$comunidad->id_comunidad);
        $comunidad->loadCount(['usuarios','incidencias']);
        return [...$this->present($comunidad),'administradores'=>$comunidad->usuarios()->whereHas('role',fn ($q)=>$q->where('nombre','administrador'))
            ->get(['id_usuario','nombre','email','activo'])];
    }
    private function present(Comunidad $community): array
    {
        $community->loadMissing('suscripcionSaas.plan');
        $subscription=$community->suscripcionSaas;
        $data=$community->toArray();
        // The list needs the commercial summary, not the full subscription or subscriber account.
        unset($data['suscripcion_saas']);
        return [...$data,'plan_mensual'=>$subscription ? [
            'id_plan'=>$subscription->plan_id,'nombre'=>$subscription->plan->nombre,
            'precio_mensual'=>$subscription->precio_acordado,'moneda'=>$subscription->moneda,
            'referencia_pyg'=>$subscription->moneda==='USD'?\App\Services\SaasPriceReference::forUsd($subscription->precio_acordado):null,
            'estado'=>SubscriptionService::status($subscription),'fecha_fin'=>$subscription->fecha_fin?->format('Y-m-d'),
        ] : null];
    }
    public function store(Request $r, AuditService $audit)
    {
        abort_unless(AccessScope::isSuper($r->user()),403);
        $data = $r->validate(['nombre'=>'required|string|max:160','direccion'=>'required|string|max:255',
            'ciudad'=>'required|string|max:120','telefono'=>'nullable|string|max:40','email_admin'=>'nullable|email|max:255']);
        return DB::transaction(function () use ($r,$audit,$data) {
            $community = Comunidad::create($data);
            $audit->record($r,'crear','comunidad',$community->id_comunidad,null,$community->toArray());
            return response()->json($community,201);
        });
    }
    public function update(Request $r, Comunidad $comunidad, AuditService $audit)
    {
        AccessScope::community($r->user(),$comunidad->id_comunidad);
        if ($r->has('activa')) abort_unless(AccessScope::isSuper($r->user()),403);
        $data = $r->validate(['nombre'=>'sometimes|required|string|max:160','direccion'=>'sometimes|required|string|max:255',
            'ciudad'=>'sometimes|required|string|max:120','telefono'=>'nullable|string|max:40','email_admin'=>'nullable|email|max:255','activa'=>'sometimes|boolean']);
        return DB::transaction(function () use ($r,$audit,$comunidad,$data) {
            $locked = Comunidad::whereKey($comunidad->id_comunidad)->lockForUpdate()->firstOrFail();
            $before = $locked->toArray();
            $locked->update($data);
            if (!$locked->activa) {
                $locked->usuarios()->get()->each(fn ($u) => $u->tokens()->delete());
            }
            $audit->record($r,'actualizar','comunidad',$locked->id_comunidad,$before,$locked->toArray());
            return $locked->loadCount(['usuarios','incidencias']);
        });
    }
    public function destroy(Request $r, Comunidad $comunidad, AuditService $audit)
    {
        abort_unless(AccessScope::isSuper($r->user()),403);
        $r->merge(['activa' => false]);
        $this->update($r,$comunidad,$audit);
        return response()->noContent();
    }
}
