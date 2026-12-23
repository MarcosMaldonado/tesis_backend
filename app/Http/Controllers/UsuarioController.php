<?php

namespace App\Http\Controllers;

use App\Models\{Role, User};
use App\Services\{AccessScope, AuditService, EmailService};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\Rule;
use Illuminate\Support\Str;

class UsuarioController extends Controller
{
    public function index(Request $request)
    {
        $request->validate(['eliminados'=>'sometimes|boolean']);
        $query = User::with('role','comunidad','proveedor','unidad');
        if ($request->boolean('eliminados')) $query->onlyTrashed();
        if (!AccessScope::isSuper($request->user())) $query->where('comunidad_id',$request->user()->comunidad_id);
        return $query->orderBy('nombre')->paginate(20);
    }

    private function data(Request $request, ?User $user = null): array
    {
        if ($request->has('email')) $request->merge(['email' => mb_strtolower(trim((string) $request->input('email')))]);
        $partial = $user ? 'sometimes|' : '';
        $data = $request->validate([
            'nombre' => $partial.'required|string|max:120',
            'email' => [$user ? 'sometimes' : 'required','email','max:255',Rule::unique('usuarios','email')->ignore($user?->id_usuario,'id_usuario')],
            'password' => ($user ? 'nullable' : 'required').'|string|min:8|max:128|confirmed',
            'telefono' => 'nullable|string|max:40', 'departamento' => 'nullable|string|max:80',
            'unidad_id'=>'nullable|integer|min:1',
            'rol' => ['sometimes',Rule::in(['vecino','administrador','proveedor'])],
            'comunidad_id' => 'nullable|integer', 'proveedor_id' => 'nullable|exists:proveedores,id_proveedor,deleted_at,NULL',
            'activo' => 'sometimes|boolean', 'rol_id' => 'prohibited',
            'debe_cambiar_password' => 'sometimes|boolean', 'enviar_acceso_correo' => 'sometimes|boolean',
        ]);
        $role = $data['rol'] ?? $user?->role?->nombre ?? 'vecino';
        if (!AccessScope::isSuper($request->user())) {
            abort_unless($role === 'vecino' && (!$user || $user->role?->nombre === 'vecino'),403,'Solo podés administrar vecinos de tu comunidad.');
            abort_if(!empty($data['proveedor_id']),403);
        }
        $communityId = $data['comunidad_id'] ?? $user?->comunidad_id ?? $request->user()->comunidad_id;
        AccessScope::community($request->user(), $communityId, true);
        abort_if($role === 'proveedor' && empty($data['proveedor_id']) && !$user?->proveedor_id,422,'Seleccioná un proveedor.');
        $result = array_intersect_key($data,array_flip(['nombre','email','telefono','departamento','unidad_id','activo']));
        $result['comunidad_id'] = $communityId;
        $result['rol_id'] = Role::where('nombre',$role)->firstOrFail()->id_rol;
        $result['proveedor_id'] = $role === 'proveedor' ? ($data['proveedor_id'] ?? $user?->proveedor_id) : null;
        if (!empty($data['password'])) {
            $result['password_hash'] = $data['password'];
            $result['debe_cambiar_password'] = $data['debe_cambiar_password'] ?? true;
            $result['credencial_version'] = (string) Str::uuid();
        }
        abort_if(($data['enviar_acceso_correo'] ?? false) && empty($data['password']),422,'Ingresá o generá una contraseña para enviar el acceso.');
        return $result;
    }

    private function sendAccess(Request $request, User $user, EmailService $emails): ?string
    {
        if (!$request->boolean('enviar_acceso_correo') || !$request->filled('password')) return null;
        abort_unless($user->activo,422,'No se envía acceso a una cuenta deshabilitada.');
        $emails->queue($user->email,'Tu acceso a '.config('app.name'),[
            'titulo'=>'Tu cuenta está lista',
            'mensaje'=>'Hola '.$user->nombre.'. Tu usuario es '.$user->email.'. Tu contraseña inicial es: '.$request->input('password')
                .($user->debe_cambiar_password ? '. Deberás cambiarla al ingresar antes de usar el sistema.' : '. Podés cambiarla desde la opción Cambiar contraseña.'),
            'url'=>rtrim(config('app.frontend_url'),'/').'/login','accion'=>'Ingresar al sistema',
            'credencial_usuario_id'=>$user->id_usuario,'credencial_version'=>$user->credencial_version,
        ]);
        return 'encolado';
    }

    public function store(Request $request, AuditService $audit, EmailService $emails)
    {
        $data = $this->data($request);
        return DB::transaction(function () use ($data,$request,$audit,$emails) {
            \App\Models\Comunidad::whereKey($data['comunidad_id'])->lockForUpdate()->firstOrFail();
            \App\Services\SubscriptionService::assertCanCreate($data['comunidad_id']);
            $data=\App\Services\UnitMembership::apply($data);
            $user = User::create($data);
            $audit->record($request,'crear','usuario',$user->id_usuario,null,$user->toArray());
            $mail = $this->sendAccess($request,$user,$emails);
            return response()->json([...$user->load('role','comunidad','proveedor')->toArray(),'correo_acceso'=>$mail],201);
        });
    }

    public function update(Request $request, User $usuario, AuditService $audit, EmailService $emails)
    {
        if (!AccessScope::isSuper($request->user())) AccessScope::community($request->user(),$usuario->comunidad_id,true);
        abort_if($usuario->id_usuario === $request->user()->id_usuario || $usuario->role?->nombre === 'superadministrador',403,'Esta cuenta no se modifica desde la administración de usuarios.');
        $data = $this->data($request,$usuario);
        return DB::transaction(function () use ($request,$usuario,$data,$audit,$emails) {
            $locked = User::whereKey($usuario->id_usuario)->lockForUpdate()->firstOrFail();
            \App\Models\Comunidad::whereKey($data['comunidad_id'])->lockForUpdate()->firstOrFail();
            $data=\App\Services\UnitMembership::apply($data,$locked);
            $before = $locked->toArray();
            if (isset($data['password_hash']) || (isset($data['email']) && $data['email'] !== $locked->email) || (isset($data['activo']) && !$data['activo'])) Password::broker()->deleteToken($locked);
            if (isset($data['email']) && $data['email'] !== $locked->email) $data['email_verified_at'] = null;
            $locked->update($data);
            $locked->tokens()->delete();
            $audit->record($request,isset($data['password_hash']) ? 'restablecer_password' : 'actualizar','usuario',$locked->id_usuario,$before,$locked->toArray());
            $mail = $this->sendAccess($request,$locked,$emails);
            return [...$locked->load('role','comunidad','proveedor')->toArray(),'correo_acceso'=>$mail];
        });
    }

    private function authorizeRemoval(Request $request, User $user): void
    {
        abort_if($user->id_usuario === $request->user()->id_usuario || $user->role?->nombre === 'superadministrador',403,'No podés eliminar tu propia cuenta ni una cuenta de superadministrador.');
        if (!AccessScope::isSuper($request->user())) {
            AccessScope::community($request->user(),$user->comunidad_id,true);
            abort_unless($user->role?->nombre === 'vecino',403,'Solo podés eliminar o restaurar vecinos de tu comunidad.');
        }
    }

    public function destroy(Request $request, User $usuario, AuditService $audit)
    {
        return DB::transaction(function () use ($request,$usuario,$audit) {
            $locked = User::whereKey($usuario->id_usuario)->lockForUpdate()->firstOrFail();
            $this->authorizeRemoval($request,$locked);
            if ($locked->comunidad_id) {
                $community = \App\Models\Comunidad::whereKey($locked->comunidad_id)->lockForUpdate()->firstOrFail();
                if ($community->activa && $locked->role?->nombre === 'administrador') {
                    abort_unless(User::where('comunidad_id',$community->id_comunidad)->where('activo',true)
                        ->whereKeyNot($locked->id_usuario)->whereHas('role',fn ($q)=>$q->where('nombre','administrador'))->exists(),
                        422,'Asigná otro administrador activo al edificio antes de eliminar esta cuenta.');
                }
            }
            $before = $locked->toArray();
            Password::broker()->deleteToken($locked);
            $locked->tokens()->delete();
            $locked->update(['activo'=>false,'credencial_version'=>(string) Str::uuid()]);
            $locked->delete();
            $audit->record($request,'eliminar','usuario',$locked->id_usuario,$before,$locked->toArray());
            return ['message'=>'Usuario eliminado del listado. Se conservaron sus incidencias, pagos y auditoría.'];
        });
    }

    public function restore(Request $request, User $usuario, AuditService $audit)
    {
        return DB::transaction(function () use ($request,$usuario,$audit) {
            $locked = User::withTrashed()->whereKey($usuario->id_usuario)->lockForUpdate()->firstOrFail();
            $this->authorizeRemoval($request,$locked);
            abort_unless($locked->trashed(),422,'La cuenta no está eliminada.');
            $before = $locked->toArray();
            $locked->restore();
            $audit->record($request,'restaurar','usuario',$locked->id_usuario,$before,$locked->toArray());
            return ['message'=>'Usuario restaurado, todavía deshabilitado. Revisá sus datos y activalo cuando corresponda.'];
        });
    }
}
