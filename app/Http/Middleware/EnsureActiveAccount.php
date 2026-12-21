<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class EnsureActiveAccount
{
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();
        abort_unless($user && $user->activo, 401, 'Tu cuenta está deshabilitada.');
        abort_unless(in_array($user->role?->nombre,['superadministrador','administrador','vecino','proveedor'],true),403,'Perfil no autorizado.');
        if ($user->role?->nombre !== 'superadministrador') {
            if ($user->role?->nombre === 'proveedor') {
                abort_unless($user->proveedor_id && $user->proveedor, 403, 'La cuenta no tiene un proveedor activo.');
            } else {
                abort_unless($user->comunidad_id && $user->comunidad?->activa, 403, 'La comunidad está deshabilitada o no está vinculada.');
            }
        }
        if ($user->debe_cambiar_password && !$request->routeIs('auth.me','auth.change-password')) {
            return response()->json(['message'=>'Debés cambiar tu contraseña antes de continuar.', 'code'=>'PASSWORD_CHANGE_REQUIRED'],403);
        }
        return $next($request);
    }
}
