<?php

namespace App\Http\Controllers;

use App\Models\Proveedor;
use App\Models\User;
use App\Services\AuditService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ProveedorController extends Controller
{
    public function index(Request $request)
    {
        $filters = $request->validate(['buscar'=>'nullable|string|max:120','estado'=>['nullable',Rule::in(['activos','inactivos','todos'])],
            'page'=>'nullable|integer|min:1','per_page'=>'nullable|integer|min:1|max:100']);
        $status = $filters['estado'] ?? 'activos';
        $query = Proveedor::withCount('incidencias');
        if ($status === 'todos') $query->withTrashed();
        elseif ($status === 'inactivos') $query->onlyTrashed();
        if (!empty($filters['buscar'])) $query->where(fn ($q)=>$q->where('nombre_completo','like','%'.$filters['buscar'].'%')
            ->orWhere('nif_ruc','like','%'.$filters['buscar'].'%')->orWhere('especialidad','like','%'.$filters['buscar'].'%'));
        return $query->orderBy('nombre_completo')->orderBy('id_proveedor')->paginate($filters['per_page'] ?? 50);
    }

    private function profile(Proveedor $provider): array
    {
        return [...$provider->loadCount('incidencias')->toArray(),
            'datos_bancarios'=>$provider->datos_bancarios ?? ($provider->cuenta_bancaria ? ['numero_cuenta'=>$provider->cuenta_bancaria] : null),
            'destino_pasarela'=>'comercio_configurado_en_adamspay',
            'modo_pago'=>config('services.adamspay.mock') ? 'demo' : 'real_pendiente_homologacion',
        ];
    }

    public function show(Proveedor $proveedor) { return $this->profile($proveedor); }

    private function data(Request $request, ?Proveedor $provider = null): array
    {
        $prefix = $provider ? 'sometimes|' : '';
        return $request->validate([
            'nombre_completo'=>$prefix.'required|string|max:180',
            'nif_ruc'=>[$provider ? 'sometimes' : 'required','string','max:40',Rule::unique('proveedores','nif_ruc')->ignore($provider?->id_proveedor,'id_proveedor')],
            'especialidad'=>$prefix.'required|string|max:120',
            'direccion'=>'nullable|string|max:255','telefono'=>'nullable|string|max:40','email'=>'nullable|email|max:255',
            'calificacion_promedio'=>'sometimes|numeric|min:0|max:5',
            'cuenta_bancaria'=>'prohibited',
            'datos_bancarios'=>'nullable|array:banco,titular,documento,tipo_cuenta,numero_cuenta,moneda',
            'datos_bancarios.banco'=>'required_with:datos_bancarios|string|max:120',
            'datos_bancarios.titular'=>'required_with:datos_bancarios|string|max:180',
            'datos_bancarios.documento'=>'required_with:datos_bancarios|string|max:40',
            'datos_bancarios.tipo_cuenta'=>['required_with:datos_bancarios',Rule::in(['ahorro','corriente'])],
            'datos_bancarios.numero_cuenta'=>'required_with:datos_bancarios|string|max:80',
            'datos_bancarios.moneda'=>['required_with:datos_bancarios',Rule::in(['PYG','USD'])],
        ]);
    }

    public function store(Request $request, AuditService $audit)
    {
        $data = $this->data($request);
        return DB::transaction(function () use ($request,$data,$audit) {
            $provider = Proveedor::create($data);
            $audit->record($request,'crear','proveedor',$provider->id_proveedor,null,$provider->toArray());
            return response()->json($this->profile($provider),201);
        });
    }

    public function update(Request $request, Proveedor $proveedor, AuditService $audit)
    {
        $data = $this->data($request,$proveedor);
        return DB::transaction(function () use ($request,$proveedor,$data,$audit) {
            $locked = Proveedor::whereKey($proveedor->id_proveedor)->lockForUpdate()->firstOrFail();
            $before = $locked->toArray();
            $bankChanged = array_key_exists('datos_bancarios',$data) && ($locked->datos_bancarios != $data['datos_bancarios'] || $locked->cuenta_bancaria !== null);
            $locked->fill($data);
            if (array_key_exists('datos_bancarios',$data)) $locked->cuenta_bancaria = null;
            $locked->save();
            $audit->record($request,$bankChanged ? 'actualizar_datos_bancarios' : 'actualizar','proveedor',$locked->id_proveedor,$before,$locked->toArray());
            return $this->profile($locked);
        });
    }

    public function destroy(Request $request, Proveedor $proveedor, AuditService $audit)
    {
        DB::transaction(function () use ($request,$proveedor,$audit) {
            $locked = Proveedor::whereKey($proveedor->id_proveedor)->lockForUpdate()->firstOrFail();
            abort_if($locked->incidencias()->whereNotIn('estado_actual',['resuelto','cerrado'])->exists(),422,
                'Reasigná o resolvé los trabajos abiertos antes de desactivar este proveedor.');
            $locked->delete();
            User::where('proveedor_id',$locked->id_proveedor)->get()->each(fn ($user)=>$user->tokens()->delete());
            $audit->record($request,'desactivar','proveedor',$locked->id_proveedor);
        });
        return response()->noContent();
    }

    public function restore(Request $request, Proveedor $proveedor, AuditService $audit)
    {
        return DB::transaction(function () use ($request,$proveedor,$audit) {
            $locked = Proveedor::withTrashed()->whereKey($proveedor->id_proveedor)->lockForUpdate()->firstOrFail();
            if ($locked->trashed()) {
                $locked->restore();
                $audit->record($request,'reactivar','proveedor',$locked->id_proveedor);
            }
            return $this->profile($locked);
        });
    }
}
