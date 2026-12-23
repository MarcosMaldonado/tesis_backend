<?php

namespace App\Services;

use App\Models\{Incidencia, Notificacion, User};

class IncidentNotifications
{
    public function __construct(private EmailService $emails, private TwilioTrial $whatsapp) {}

    public function notify(Incidencia $incident, string $event): void
    {
        $query = User::where('activo', true);
        if ($event === 'creada') {
            $query->where(function ($q) use ($incident) {
                $q->where('id_usuario',$incident->vecino_id)->orWhere(fn ($admins)=>$admins
                    ->where('comunidad_id',$incident->comunidad_id)->whereHas('role',fn ($role)=>$role->where('nombre','administrador')));
            });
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
            $state = ucfirst(str_replace('_',' ',$incident->estado_actual));
            $message = 'Hola '.$recipient->nombre.'. ';
            if ($event === 'creada') {
                $message .= ((int)$recipient->id_usuario === (int)$incident->vecino_id ? 'Tu incidencia ' : 'La incidencia ')
                    .'«'.$incident->titulo.'» fue creada correctamente. Estado: '.$state.'.';
            } elseif ($event === 'asignada') {
                $message .= 'Se asignó el proveedor '.($incident->proveedor?->nombre_completo ?? 'seleccionado')
                    .' a la incidencia «'.$incident->titulo.'». Estado: '.$state.'.';
            } else {
                $history = $incident->historial()->first();
                $previous = $history?->estado_anterior ? ucfirst(str_replace('_',' ',$history->estado_anterior)) : null;
                $message .= 'La incidencia «'.$incident->titulo.'» '.($previous ? 'cambió de '.$previous.' a '.$state : 'ahora está en estado '.$state).'.';
            }
            $message .= ' Ingresá al sistema para ver los detalles.';
            Notificacion::create(['tipo' => 'sistema','asunto' => $subject,'mensaje' => $message,'usuario_id' => $recipient->id_usuario]);
            $this->emails->queue($recipient->email,$subject,[
                'titulo' => $subject, 'mensaje' => $message,
                'url' => rtrim(config('app.frontend_url'),'/').'/incidencias/'.$incident->id_incidencia,
                'accion'=>'Ver incidencia','incidencia_id'=>$incident->id_incidencia,'incidente_usuario_id'=>$recipient->id_usuario,
            ]);
        }
        try { $this->whatsapp->queueIncident($incident,$event); }
        catch (\Throwable $error) {
            \Illuminate\Support\Facades\Log::warning('No se pudo preparar WhatsApp de prueba.',['incidencia_id'=>$incident->id_incidencia]);
        }
    }
}
