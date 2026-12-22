<?php

namespace App\Services;

use App\Models\{Comunidad, Incidencia, Pago, User};
use Illuminate\Database\Eloquent\Builder;

class AccessScope
{
    public static function isSuper(User $user): bool
    {
        return $user->role?->nombre === 'superadministrador';
    }

    public static function manager(User $user): void
    {
        abort_unless(in_array($user->role?->nombre, ['administrador', 'superadministrador'], true), 403);
    }

    public static function community(User $user, ?int $id, bool $active = false): Comunidad
    {
        abort_unless($id && (self::isSuper($user) || (int) $user->comunidad_id === $id), 403, 'Comunidad fuera de tu alcance.');
        $community = Comunidad::findOrFail($id);
        abort_if($active && !$community->activa, 403, 'La comunidad está deshabilitada.');
        return $community;
    }

    public static function incidents(User $user): Builder
    {
        $query = Incidencia::query();
        if (self::isSuper($user)) {
            return $query;
        }
        if ($user->role?->nombre === 'proveedor') {
            return $user->proveedor_id
                ? $query->where('proveedor_id', $user->proveedor_id)
                : $query->whereRaw('1 = 0');
        }
        return $user->comunidad_id
            ? $query->where('comunidad_id', $user->comunidad_id)
            : $query->whereRaw('1 = 0');
    }

    public static function incident(User $user, Incidencia $incident, bool $write = false): void
    {
        abort_unless(self::incidents($user)->whereKey($incident->getKey())->exists(), 403, 'Incidencia fuera de tu alcance.');
        if ($write) {
            abort_unless($incident->comunidad?->activa, 403, 'La comunidad está deshabilitada.');
        }
    }

    public static function payments(User $user): Builder
    {
        $query = Pago::query();
        if (self::isSuper($user)) {
            return $query;
        }
        if ($user->role?->nombre === 'administrador' && $user->comunidad_id) {
            return $query->where('comunidad_id', $user->comunidad_id);
        }
        if ($user->role?->nombre === 'vecino') {
            // Being the historical payer does not grant access to confidential repair budgets.
            return $query->where('usuario_id', $user->id_usuario)->whereIn('tipo', ['alquiler', 'expensa']);
        }
        return $query->where('usuario_id', $user->id_usuario);
    }
}
