<?php

namespace App\Http\Controllers;

use App\Models\{Invitacion, Role, User};
use App\Services\{AccountEmails, AuditService};
use Illuminate\Http\{JsonResponse, Request};
use Illuminate\Support\Facades\{DB, Hash};
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function login(Request $request, AuditService $audit): JsonResponse
    {
        $data = $request->validate(['email' => 'required|email', 'password' => 'required|string']);
        $user = User::with(['role','comunidad'])->where('email', mb_strtolower($data['email']))->where('activo', true)->first();
        if (!$user || !Hash::check($data['password'], $user->password_hash)) {
            $audit->record($request,'acceso_rechazado','usuario',$user?->id_usuario);
            throw ValidationException::withMessages(['email' => 'Credenciales incorrectas.']);
        }
        abort_unless($user->role?->nombre === 'superadministrador'
            || ($user->role?->nombre === 'proveedor' ? (bool) $user->proveedor : (bool) $user->comunidad?->activa), 403, 'La cuenta no tiene una vinculación activa.');
        return DB::transaction(function () use ($request,$user,$data,$audit) {
            $locked = User::whereKey($user->id_usuario)->lockForUpdate()->firstOrFail();
            // A concurrent administrative reset must invalidate the password checked above.
            abort_unless($locked->activo && Hash::check($data['password'],$locked->password_hash),422,'Las credenciales cambiaron. Volvé a ingresar.');
            $locked->tokens()->delete();
            $request->setUserResolver(fn () => $locked);
            $audit->record($request,'iniciar_sesion','usuario',$locked->id_usuario);
            return $this->session($locked);
        });
    }

    public function register(Request $request, AuditService $audit): JsonResponse
    {
        $request->merge(['email' => mb_strtolower(trim((string) $request->input('email')))]);
        $data = $request->validate([
            'codigo' => 'required|string|max:128', 'nombre' => 'required|string|max:120',
            'email' => 'required|email|max:255|unique:usuarios,email',
            'password' => 'required|string|min:8|max:128|confirmed', 'telefono' => 'nullable|string|max:40',
            'rol_id' => 'prohibited', 'role' => 'prohibited', 'comunidad_id' => 'prohibited',
            'proveedor_id' => 'prohibited', 'departamento' => 'prohibited', 'unidad_id'=>'prohibited', 'activo' => 'prohibited',
        ]);
        return DB::transaction(function () use ($data, $request, $audit) {
            $invitation = Invitacion::where('codigo_hash', hash('sha256', trim($data['codigo'])))->lockForUpdate()->first();
            if (!$invitation || !$invitation->disponible()) {
                throw ValidationException::withMessages(['codigo' => 'La invitación no es válida, venció o ya fue utilizada.']);
            }
            if ($invitation->email && $invitation->email !== $data['email']) {
                throw ValidationException::withMessages(['email' => 'Usá el correo al que se envió esta invitación.']);
            }
            \App\Models\Comunidad::whereKey($invitation->comunidad_id)->lockForUpdate()->firstOrFail();
            \App\Services\SubscriptionService::assertCanCreate($invitation->comunidad_id);
            $membership=\App\Services\UnitMembership::apply(['comunidad_id'=>$invitation->comunidad_id,
                'unidad_id'=>$invitation->unidad_id,'departamento'=>$invitation->departamento]);
            $user = User::create([
                'nombre' => $data['nombre'], 'email' => $data['email'], 'password_hash' => $data['password'],
                'telefono' => $data['telefono'] ?? null,
                'rol_id' => Role::where('nombre','vecino')->firstOrFail()->id_rol,
                'comunidad_id' => $invitation->comunidad_id, 'departamento' => $membership['departamento'],
                'unidad_id'=>$membership['unidad_id'],'activo' => true,
            ]);
            $invitation->update(['usada_en' => now(), 'usuario_id' => $user->id_usuario]);
            $audit->record($request, 'registro_invitacion', 'usuario', $user->id_usuario, null, [
                'invitacion_id' => $invitation->id_invitacion, 'comunidad_id' => $user->comunidad_id,
            ]);
            app(AccountEmails::class)->verification($user);
            return $this->session($user, 201);
        });
    }

    private function session(User $user, int $status = 200): JsonResponse
    {
        $expires = now()->addHours(max(1, config('access.token_hours',12)));
        return response()->json([
            'token' => $user->createToken('web', ['*'], $expires)->plainTextToken,
            'expires_at' => $expires->toIso8601String(), 'user' => $user->load('role','comunidad','proveedor'),
        ], $status);
    }

    public function me(Request $request): JsonResponse { return response()->json($request->user()->load('role','comunidad','proveedor')); }

    public function changePassword(Request $request, AuditService $audit): JsonResponse
    {
        $data = $request->validate([
            'password_actual'=>'required|string|max:128',
            'password'=>'required|string|min:8|max:128|confirmed|different:password_actual',
        ]);
        return DB::transaction(function () use ($request,$data,$audit) {
            $user = User::whereKey($request->user()->id_usuario)->lockForUpdate()->firstOrFail();
            if (!Hash::check($data['password_actual'],$user->password_hash)) {
                throw ValidationException::withMessages(['password_actual'=>'La contraseña actual no es correcta.']);
            }
            $user->update(['password_hash'=>$data['password'],'debe_cambiar_password'=>false,'credencial_version'=>(string) Str::uuid()]);
            Password::broker()->deleteToken($user);
            $user->tokens()->delete();
            $audit->record($request,'cambiar_password','usuario',$user->id_usuario);
            return $this->session($user);
        });
    }
    public function logout(Request $request, AuditService $audit): JsonResponse
    {
        $audit->record($request,'cerrar_sesion','usuario',$request->user()->id_usuario);
        $request->user()->currentAccessToken()?->delete();
        return response()->json(['message' => 'Sesión cerrada.']);
    }
}
