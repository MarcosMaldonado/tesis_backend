<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\URL;

class AccountEmails
{
    public static function eligible(?User $user): bool
    {
        if (!$user?->activo) return false;
        return match ($user->role?->nombre) {
            'superadministrador'=>true,
            'administrador','vecino'=>(bool) $user->comunidad?->activa,
            'proveedor'=>(bool) $user->proveedor,
            default=>false,
        };
    }

    public function reset(User $user, string $token): void
    {
        $fragment = http_build_query(['token'=>$token,'email'=>$user->email],'','&',PHP_QUERY_RFC3986);
        app(EmailService::class)->queue($user->email,'Restablecer tu contraseña',[
            'titulo'=>'Elegí una nueva contraseña',
            'mensaje'=>'Recibimos una solicitud para recuperar tu acceso. El enlace es de un solo uso y vence en '.config('auth.passwords.users.expire',60).' minutos. Si no lo solicitaste, ignorá este mensaje; tu contraseña no cambió.',
            'url'=>rtrim(config('app.frontend_url'),'/').'/restablecer-contrasena#'.$fragment,'accion'=>'Restablecer contraseña',
            'recuperacion_usuario_id'=>$user->id_usuario,'recuperacion_token'=>$token,'recuperacion_version'=>$user->credencial_version,
        ]);
    }

    public function verification(User $user): void
    {
        $expires = now()->addMinutes(60);
        $path = URL::temporarySignedRoute('verification.verify',$expires,['id'=>$user->id_usuario,'hash'=>sha1($user->email)],absolute:false);
        $query = [];parse_str(parse_url($path,PHP_URL_QUERY),$query);
        $fragment = http_build_query(['id'=>$user->id_usuario,'hash'=>sha1($user->email),...$query],'','&',PHP_QUERY_RFC3986);
        app(EmailService::class)->queue($user->email,'Verificá tu correo electrónico',[
            'titulo'=>'Confirmá tu dirección de correo',
            'mensaje'=>'Confirmá que esta dirección te pertenece para mantener tus avisos y tu acceso actualizados. El enlace vence en 60 minutos. No se modifica tu contraseña.',
            'url'=>rtrim(config('app.frontend_url'),'/').'/verificar-correo#'.$fragment,'accion'=>'Verificar mi correo',
            'verificacion_usuario_id'=>$user->id_usuario,'verificacion_vence_en'=>$expires->toIso8601String(),
        ]);
    }
}
