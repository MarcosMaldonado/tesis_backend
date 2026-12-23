<?php

namespace App\Jobs;

use App\Models\{EnvioCorreo, User};
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Facades\{Http, Log, Mail};
use Illuminate\Support\Facades\Password;
use App\Services\AccountEmails;
use RuntimeException;
use Throwable;

class SendEmail implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;
    public int $timeout = 40;
    public function __construct(public int $deliveryId) {}
    public function backoff(): array { return [30, 120, 600]; }
    public function middleware(): array { return [(new WithoutOverlapping('mail-'.$this->deliveryId))->releaseAfter(45)->expireAfter(90)]; }

    public function handle(): void
    {
        $delivery = EnvioCorreo::findOrFail($this->deliveryId);
        if ($delivery->enviado_en || in_array($delivery->estado,['cancelado','fallido'],true)) return;
        if ($delivery->invitacion_id && !$delivery->invitacion?->disponible()) {
            $delivery->update(['estado' => 'cancelado']);
            return;
        }
        $content = $delivery->contenido;
        if (isset($content['incidente_usuario_id'])) {
            $user = User::find($content['incidente_usuario_id']);
            if (!AccountEmails::eligible($user) || $user->email !== $delivery->destinatario
                || !\App\Services\AccessScope::incidents($user)->whereKey($content['incidencia_id'])->exists()) {
                $delivery->update(['estado'=>'cancelado']);
                return;
            }
        }
        if (isset($content['recuperacion_usuario_id']) || isset($content['verificacion_usuario_id'])) {
            $user = User::find($content['recuperacion_usuario_id'] ?? $content['verificacion_usuario_id']);
            $valid = AccountEmails::eligible($user) && $user->email === $delivery->destinatario;
            if ($valid && isset($content['recuperacion_usuario_id'])) $valid = $user->credencial_version === ($content['recuperacion_version'] ?? null)
                && Password::broker()->tokenExists($user,$content['recuperacion_token']);
            if ($valid && isset($content['verificacion_usuario_id'])) $valid = !$user->email_verified_at
                && \Carbon\Carbon::parse($content['verificacion_vence_en'])->isFuture();
            if (!$valid) {
                $delivery->update(['estado'=>'cancelado','contenido'=>['titulo'=>'Enlace cancelado','mensaje'=>'Enlace obsoleto o cuenta inactiva.']]);
                return;
            }
        }
        if (isset($content['credencial_usuario_id'])) {
            $user = User::find($content['credencial_usuario_id']);
            if (!$user?->activo || !$user->credencial_version || $user->credencial_version !== ($content['credencial_version'] ?? null)
                || $user->email !== $delivery->destinatario
                || ($user->role?->nombre !== 'superadministrador' && !$user->comunidad?->activa)) {
                $delivery->update(['estado'=>'cancelado','contenido'=>['titulo'=>'Acceso cancelado','mensaje'=>'Credencial obsoleta o cuenta inactiva.']]);
                return;
            }
        }
        $delivery->increment('intentos');
        $html = view('emails.transactional', $content)->render();
        $from = config('mail.from.address');
        $name = config('mail.from.name');
        if (config('services.sendgrid.enabled')) {
            $key = config('services.sendgrid.api_key');
            if (!$key) throw new RuntimeException('SendGrid no está configurado.');
            $response = Http::withToken($key)->timeout(15)->post('https://api.sendgrid.com/v3/mail/send', [
                'personalizations' => [['to' => [['email' => $delivery->destinatario]], 'custom_args' => ['delivery_id' => (string) $delivery->id]]],
                'from' => ['email' => $from, 'name' => $name], 'subject' => $delivery->asunto,
                'tracking_settings'=>['click_tracking'=>['enable'=>false,'enable_text'=>false],'open_tracking'=>['enable'=>false]],
                'content' => [
                    ['type' => 'text/plain', 'value' => ($content['mensaje'] ?? '')."\n".($content['url'] ?? '')],
                    ['type' => 'text/html', 'value' => $html],
                ],
            ]);
            if ($response->status() !== 202) throw new RuntimeException('SendGrid rechazó el envío (HTTP '.$response->status().').');
            $delivery->update(['proveedor' => 'sendgrid', 'referencia' => $response->header('X-Message-Id')]);
        } else {
            Mail::html($html, function ($message) use ($delivery, $from, $name) {
                $message->from($from, $name)->to($delivery->destinatario)->subject($delivery->asunto);
            });
            $delivery->update(['proveedor' => config('mail.default')]);
        }
        $delivery->update(['estado' => 'enviado', 'enviado_en' => now()]);
        if (isset($content['credencial_usuario_id']) || isset($content['recuperacion_usuario_id']) || isset($content['verificacion_usuario_id'])) {
            $delivery->update(['contenido'=>['titulo'=>'Acceso enviado','mensaje'=>'El contenido sensible fue retirado después del envío.']]);
        }
    }

    public function failed(?Throwable $exception): void
    {
        $delivery = EnvioCorreo::find($this->deliveryId);
        if ($delivery && !$delivery->enviado_en) {
            $data = ['estado'=>'fallido'];
            $content = $delivery->contenido;
            if (isset($content['credencial_usuario_id']) || isset($content['recuperacion_usuario_id']) || isset($content['verificacion_usuario_id'])) $data['contenido'] = ['titulo'=>'Envío fallido','mensaje'=>'Solicitá un nuevo enlace o acceso.'];
            $delivery->update($data);
        }
        Log::warning('No fue posible enviar el correo encolado.', ['delivery_id' => $this->deliveryId]);
    }
}
