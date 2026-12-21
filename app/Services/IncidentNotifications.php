<?php

namespace App\Services;

use App\Models\{Incidencia, Notificacion, User};

class IncidentNotifications
{
    public function __construct(private EmailService $emails) {}

    public function notify(Incidencia $incident, string $event): void
    {
        $query = User::where('activo', true);
        if ($event === 'creada') {
            $query->where('comunidad_id',$incident->comunidad_id)->whereHas('role',fn ($q) => $q->where('nombre','administrador'));
        } elseif ($event === 'asignada') {
            $query->where(function ($q) use ($incident) {
                $q->where('id_usuario',$incident->vecino_id);
                if ($incident->proveedor_id) $q->orWhere('proveedor_id',$incident->proveedor_id);
            });
        } else {
            $query->where('id_usuario',$incident->vecino_id);
        }
        foreach ($query->get() as $recipient) {
            $subject = match ($event) {
                'creada' => 'Nueva incidencia', 'asignada' => 'Proveedor asignado', default => 'Incidencia actualizada',
            };
            $message = $incident->titulo.': '.str_replace('_',' ',$incident->estado_actual);
            Notificacion::create(['tipo' => 'sistema','asunto' => $subject,'mensaje' => $message,'usuario_id' => $recipient->id_usuario]);
            $this->emails->queue($recipient->email,$subject,[
                'titulo' => $subject, 'mensaje' => $message,
                'url' => rtrim(config('app.frontend_url'),'/').'/incidencias/'.$incident->id_incidencia,
            ]);
        }
    }
}
