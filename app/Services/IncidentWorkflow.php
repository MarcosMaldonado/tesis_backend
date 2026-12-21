<?php

namespace App\Services;

use App\Models\{Incidencia, User};
use Illuminate\Validation\ValidationException;

class IncidentWorkflow
{
    public const STATES = ['pendiente','asignado','en_proceso','requiere_repuesto','resuelto','cerrado'];
    public const TRANSITIONS = [
        'pendiente' => [], // Assignment is the only way to begin attention.
        'asignado' => ['en_proceso'],
        'en_proceso' => ['requiere_repuesto','resuelto'],
        'requiere_repuesto' => ['en_proceso'],
        'resuelto' => ['cerrado','en_proceso'],
        'cerrado' => [],
    ];

    public function available(User $user, Incidencia $incident): array
    {
        if (!in_array($user->role?->nombre,['administrador','superadministrador','proveedor'],true)) return [];
        $next = self::TRANSITIONS[$incident->estado_actual] ?? [];
        if ($user->role?->nombre === 'proveedor') {
            if ((int) $user->proveedor_id !== (int) $incident->proveedor_id || $incident->estado_actual === 'resuelto') return [];
            $next = array_values(array_diff($next,['cerrado']));
        }
        return $next;
    }

    public function validate(User $user, Incidencia $incident, string $next, ?string $comment): void
    {
        if (!in_array($next,$this->available($user,$incident),true)) {
            throw ValidationException::withMessages(['estado' => 'Esta transición no está permitida para tu rol y el estado actual.']);
        }
        if (in_array($next,['resuelto','cerrado'],true) || ($incident->estado_actual === 'resuelto' && $next === 'en_proceso')) {
            if (!trim((string) $comment)) throw ValidationException::withMessages(['comentario' => 'Indicá el motivo o la evidencia de esta acción.']);
        }
    }
}
