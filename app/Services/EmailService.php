<?php

namespace App\Services;

use App\Jobs\SendEmail;
use App\Models\EnvioCorreo;

class EmailService
{
    public function queue(string $to, string $subject, array $content, ?int $invitation = null): EnvioCorreo
    {
        $delivery = EnvioCorreo::create([
            'invitacion_id' => $invitation, 'destinatario' => $to,
            'asunto' => $subject, 'contenido' => $content,
        ]);
        \Illuminate\Support\Facades\DB::afterCommit(function () use ($delivery) {
            try {
                SendEmail::dispatch($delivery->id);
                EnvioCorreo::whereKey($delivery->id)->where('estado','pendiente')->whereNull('enviado_en')->update(['estado'=>'encolado']);
            }
            catch (\Throwable $error) {
                \Illuminate\Support\Facades\Log::warning('Correo pendiente de reencolar.', ['delivery_id' => $delivery->id]);
            }
        });
        return $delivery;
    }
}
