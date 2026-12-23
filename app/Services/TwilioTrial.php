<?php

namespace App\Services;

use App\Jobs\SendTrialWhatsapp;
use App\Models\{EnvioWhatsappPrueba, Incidencia, User};
use Illuminate\Support\Facades\{DB, Http, Log, RateLimiter};
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class TwilioTrial
{
    private const STATUSES = ['accepted','scheduled','queued','sending','sent','delivered','read','failed','undelivered','canceled'];

    public static function phone(?string $number): ?string
    {
        $number = preg_replace('/[\s().-]/','',trim((string) $number));
        $number = preg_replace('/^whatsapp:/','',$number);
        return preg_match('/^\+[1-9][0-9]{7,14}$/D',$number) ? 'whatsapp:'.$number : null;
    }

    public function configuration(): array
    {
        $c = config('services.twilio_trial');
        $missing = [];
        if (!preg_match('/^AC[a-fA-F0-9]{32}$/D',(string) $c['account_sid'])) $missing[]='TWILIO_ACCOUNT_SID';
        if (!preg_match('/^[a-fA-F0-9]{32}$/D',(string) $c['auth_token'])) $missing[]='TWILIO_AUTH_TOKEN';
        if (!self::phone($c['from'])) $missing[]='TWILIO_WHATSAPP_FROM';
        if (!self::phone($c['to'])) $missing[]='TWILIO_WHATSAPP_TEST_TO';
        if (!preg_match('/^HX[a-fA-F0-9]{32}$/D',(string) $c['content_sid'])) $missing[]='TWILIO_WHATSAPP_CONTENT_SID';
        if (!$c['consent']) $missing[]='TWILIO_WHATSAPP_TEST_CONSENT';
        return ['habilitado'=>(bool) $c['enabled'],'listo'=>(bool) $c['enabled'] && !$missing,
            'faltantes'=>$missing,'eventos_habilitados'=>(bool) $c['events_enabled'],
            'usuario_prueba_configurado'=>is_numeric($c['user_id']) && (int) $c['user_id']>0,
            'modo'=>'trial_plantilla_predefinida','destino'=>'Solo el número autorizado del archivo privado'];
    }

    public function queueManual(): EnvioWhatsappPrueba
    {
        if (!$this->configuration()['listo']) throw new RuntimeException('Completá y habilitá la configuración privada de Twilio primero.');
        return $this->queue('manual:'.Str::uuid(),'prueba_manual');
    }

    public function queueIncident(Incidencia $incident, string $event): void
    {
        if (!$this->configuration()['listo'] || !config('services.twilio_trial.events_enabled')) return;
        if (!in_array($event,['creada','actualizada','asignada'],true)) return;
        $user = User::find($incident->vecino_id);
        if (!$this->eligible($user,$incident)) return;
        $history = $incident->historial()->max('id_historial') ?? 0;
        $this->queue('incidencia:'.$incident->id_incidencia.':'.$event.':'.$history,$event,$user,$incident);
    }

    private function eligible(?User $user, Incidencia $incident): bool
    {
        return $user && AccountEmails::eligible($user) && $incident->comunidad?->activa
            && (int) $user->id_usuario === (int) config('services.twilio_trial.user_id')
            && (int) $user->comunidad_id === (int) $incident->comunidad_id
            && self::phone($user->telefono) !== null
            && self::phone($user->telefono) === self::phone(config('services.twilio_trial.to'));
    }

    private function queue(string $key, string $event, ?User $user=null, ?Incidencia $incident=null): EnvioWhatsappPrueba
    {
        $delivery = EnvioWhatsappPrueba::firstOrCreate(['clave_evento'=>hash('sha256',$key)],[
            'usuario_id'=>$user?->id_usuario,'incidencia_id'=>$incident?->id_incidencia,'evento'=>$event,
            'destinatario'=>self::phone(config('services.twilio_trial.to')),
            'content_sid'=>config('services.twilio_trial.content_sid'),
        ]);
        if ($delivery->wasRecentlyCreated) DB::afterCommit(function () use ($delivery) {
            try {
                SendTrialWhatsapp::dispatch($delivery->id);
                EnvioWhatsappPrueba::whereKey($delivery->id)->where('estado','pendiente')->update(['estado'=>'encolado']);
            } catch (Throwable $error) {
                Log::warning('WhatsApp de prueba pendiente de encolado.',['delivery_id'=>$delivery->id]);
            }
        });
        return $delivery;
    }

    public function send(int $id): void
    {
        $delivery = EnvioWhatsappPrueba::findOrFail($id);
        if (!in_array($delivery->estado,['pendiente','encolado'],true)) return;
        $incident = $delivery->incidencia_id ? Incidencia::find($delivery->incidencia_id) : null;
        $valid = $this->configuration()['listo']
            && $delivery->destinatario === self::phone(config('services.twilio_trial.to'))
            && $delivery->content_sid === config('services.twilio_trial.content_sid');
        if ($delivery->incidencia_id) $valid = $valid && config('services.twilio_trial.events_enabled') && $incident
            && $this->eligible(User::find($delivery->usuario_id),$incident);
        if (!$valid) {
            $delivery->update(['estado'=>'cancelado','codigo_error'=>'configuracion_o_destino_cambio']);
            return;
        }
        // Atomically claim once, before contacting the provider.
        if (!EnvioWhatsappPrueba::whereKey($id)->whereIn('estado',['pendiente','encolado'])
            ->update(['estado'=>'enviando','solicitado_en'=>now()])) return;
        if (!RateLimiter::attempt('twilio-trial:'.hash('sha256',$delivery->destinatario),10,fn()=>true,86400)) {
            $delivery->update(['estado'=>'fallido','codigo_error'=>'limite_prueba_24h']);
            return;
        }
        try {
            $response = $this->client()->post($this->base().'/Messages.json',[
                'From'=>self::phone(config('services.twilio_trial.from')),
                'To'=>$delivery->destinatario,'ContentSid'=>$delivery->content_sid,
            ]);
            $sid = $response->json('sid');
            if ($response->successful() && is_string($sid) && preg_match('/^(SM|MM)[a-fA-F0-9]{32}$/D',$sid)) {
                $status = $response->json('status');
                $delivery->update(['referencia'=>$sid,'estado'=>in_array($status,self::STATUSES,true)?$status:'accepted',
                    'http_status'=>$response->status(),'codigo_error'=>$this->errorCode($response->json('error_code'))]);
            } else {
                $delivery->update(['estado'=>$response->clientError()?'fallido':'indeterminado',
                    'http_status'=>$response->status(),'codigo_error'=>$this->errorCode($response->json('code')) ?? 'respuesta_no_confirmada']);
            }
        } catch (Throwable $error) {
            // Never log provider response bodies, request authorization or exception text.
            $delivery->update(['estado'=>'indeterminado','codigo_error'=>'conexion_o_respuesta_no_confirmada']);
        }
    }

    public function refresh(EnvioWhatsappPrueba $delivery): EnvioWhatsappPrueba
    {
        if (!$this->configuration()['listo'] || !preg_match('/^(SM|MM)[a-fA-F0-9]{32}$/D',(string) $delivery->referencia)) {
            throw new RuntimeException('No hay un mensaje confirmado para consultar o la configuración no está lista.');
        }
        try {
            $response = $this->client()->get($this->base().'/Messages/'.$delivery->referencia.'.json');
            if (!$response->successful() || $response->json('sid') !== $delivery->referencia
                || $response->json('account_sid') !== config('services.twilio_trial.account_sid')
                || self::phone($response->json('to')) !== $delivery->destinatario
                || !in_array($response->json('status'),self::STATUSES,true)) throw new RuntimeException();
            $delivery->update(['estado'=>$response->json('status'),'codigo_error'=>$this->errorCode($response->json('error_code')),'consultado_en'=>now()]);
        } catch (Throwable $error) {
            throw new RuntimeException('No se pudo verificar el estado en Twilio; revisá la consola del proveedor.');
        }
        return $delivery->fresh();
    }

    private function errorCode(mixed $code): ?string { return is_scalar($code) && preg_match('/^[0-9]{1,10}$/D',(string) $code) ? (string) $code : null; }
    private function base(): string { return 'https://api.twilio.com/2010-04-01/Accounts/'.config('services.twilio_trial.account_sid'); }
    private function client(): \Illuminate\Http\Client\PendingRequest
    {
        return Http::withBasicAuth(config('services.twilio_trial.account_sid'),config('services.twilio_trial.auth_token'))
            ->asForm()->acceptJson()->connectTimeout(5)->timeout(15)->withOptions(['allow_redirects'=>false]);
    }
}
