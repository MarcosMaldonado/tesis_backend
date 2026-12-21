<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\{AccountEmails, AuditService};
use App\Services\EmailService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB, Hash, Password, RateLimiter, URL};
use Illuminate\Support\{Str, Timebox};
use Illuminate\Validation\ValidationException;

class AccountRecoveryController extends Controller
{
    public function forgot(Request $request, AccountEmails $emails)
    {
        $request->merge(['email'=>mb_strtolower(trim((string) $request->input('email')))]);
        $data = $request->validate(['email'=>'required|email|max:255']);
        // Uniform response and a minimum execution window for existing/unknown/disabled accounts.
        app(Timebox::class)->call(function () use ($data,$emails) {
            $key = 'reset-request:'.hash('sha256',$data['email']);
            if (RateLimiter::tooManyAttempts($key,1)) return;
            RateLimiter::hit($key,60);
            DB::transaction(function () use ($data,$emails) {
                $user = User::where('email',$data['email'])->lockForUpdate()->first();
                if (!AccountEmails::eligible($user)) return;
                Password::broker()->sendResetLink(['email'=>$user->email,'activo'=>true],fn ($target,$token)=>$emails->reset($target,$token));
            });
        },300000);
        return ['message'=>'Si la cuenta existe y está habilitada, recibirás un enlace para restablecer la contraseña. Revisá también la carpeta de spam.'];
    }

    public function reset(Request $request, AuditService $audit)
    {
        $request->merge(['email'=>mb_strtolower(trim((string) $request->input('email')))]);
        $data = $request->validate(['email'=>'required|email|max:255','token'=>'required|string|max:256',
            'password'=>'required|string|min:8|max:128|confirmed']);
        return DB::transaction(function () use ($request,$data,$audit) {
            $user = User::where('email',$data['email'])->lockForUpdate()->first();
            if (!AccountEmails::eligible($user)) $this->invalidLink();
            $status = Password::broker()->reset($data,function (User $target,string $password) use ($request,$audit) {
                if (Hash::check($password,$target->password_hash)) throw ValidationException::withMessages(['password'=>'Elegí una contraseña diferente de la anterior.']);
                $target->forceFill(['password_hash'=>$password,'debe_cambiar_password'=>false,
                    'credencial_version'=>(string) Str::uuid(),'remember_token'=>Str::random(60),
                    'email_verified_at'=>$target->email_verified_at ?? now()])->save();
                $target->tokens()->delete();
                $request->setUserResolver(fn ()=>$target);
                $audit->record($request,'recuperar_password','usuario',$target->id_usuario);
                app(EmailService::class)->queue($target->email,'Tu contraseña fue restablecida',[
                    'titulo'=>'Cambio de contraseña confirmado',
                    'mensaje'=>'La contraseña de tu cuenta fue restablecida y se cerraron las sesiones anteriores. Si no realizaste este cambio, contactá de inmediato con la administración de tu edificio.',
                    'url'=>rtrim(config('app.frontend_url'),'/').'/login','accion'=>'Ingresar al sistema',
                ]);
            });
            if ($status !== Password::PASSWORD_RESET) $this->invalidLink();
            return ['message'=>'Contraseña restablecida. Se cerraron las sesiones anteriores. Ingresá con tu nueva contraseña.'];
        });
    }

    private function invalidLink(): never
    {
        throw ValidationException::withMessages(['token'=>'El enlace no es válido, venció o ya fue utilizado. Solicitá uno nuevo.']);
    }

    public function resendVerification(Request $request, AccountEmails $emails, AuditService $audit)
    {
        DB::transaction(function () use ($request,$emails,$audit) {
            $user = User::whereKey($request->user()->id_usuario)->lockForUpdate()->firstOrFail();
            if ($user->email_verified_at) return;
            $key = 'verify-request:'.$user->id_usuario;
            if (RateLimiter::tooManyAttempts($key,1)) return;
            RateLimiter::hit($key,60);
            $emails->verification($user);
            $audit->record($request,'solicitar_verificacion','usuario',$user->id_usuario);
        });
        return ['message'=>'Si tu correo está pendiente de verificación, el mensaje quedó encolado. Esperá un minuto antes de solicitar otro.'];
    }

    public function verify(Request $request, string $id, string $hash, AuditService $audit)
    {
        $signature = $request->validate(['expires'=>'required|integer|min:1','signature'=>'required|string|regex:/^[a-f0-9]{64}$/']);
        // Carry the signed parameters in the POST body so access logs do not retain a usable link.
        $signed = Request::create($request->url(),'GET',$signature);
        abort_unless(URL::hasValidSignature($signed,absolute:false),403,'El enlace venció o no es válido.');
        return DB::transaction(function () use ($request,$id,$hash,$audit) {
            $user = User::whereKey($id)->lockForUpdate()->first();
            abort_unless(AccountEmails::eligible($user) && hash_equals(sha1($user->email),$hash),422,'El enlace no es válido o la cuenta no está habilitada.');
            if (!$user->email_verified_at) {
                $user->update(['email_verified_at'=>now()]);
                $request->setUserResolver(fn ()=>$user);
                $audit->record($request,'verificar_correo','usuario',$user->id_usuario);
            }
            return ['message'=>'Correo electrónico verificado correctamente.'];
        });
    }
}
