<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('twilio:trial-check', function () {
    $this->line(json_encode(app(\App\Services\TwilioTrial::class)->configuration(),JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE));
})->purpose('Revisar configuración WhatsApp trial sin mostrar secretos ni enviar mensajes');

Artisan::command('twilio:trial-send {--send : Autorizar un único mensaje real de la plantilla predefinida al número de prueba}', function () {
    if (!$this->option('send')) {
        $this->info('No se envió ningún mensaje. Usá --send para autorizar una prueba al número configurado.');
        return 0;
    }
    try {
        $delivery=app(\App\Services\TwilioTrial::class)->queueManual();
        $this->info('Prueba encolada #'.$delivery->id.'. Consumirá la cuota de Twilio. Consultá twilio:trial-status '.$delivery->id.' --refresh después de procesarla.');
        return 0;
    } catch (\Throwable $error) {
        $this->error('No se pudo encolar la prueba. Revisá twilio:trial-check y la conexión con la cola.');
        return 1;
    }
})->purpose('Encolar una prueba explícita, sin texto libre ni destinatarios arbitrarios');

Artisan::command('twilio:trial-status {id?} {--refresh : Consultar el estado en Twilio, sin reenviar}', function () {
    try {
        $id=$this->argument('id');
        if ($id !== null && (!ctype_digit($id) || (int)$id<1)) { $this->error('Indicá un ID de envío válido.');return 1; }
        if ($this->option('refresh') && !$id) { $this->error('Indicá un ID para consultar en Twilio.');return 1; }
        $query=\App\Models\EnvioWhatsappPrueba::query();
        if ($id) $query->whereKey((int)$id);
        $deliveries=$query->latest('id')->limit(10)->get();
        if ($deliveries->isEmpty()) { $this->info('No hay envíos de prueba para mostrar.');return 0; }
        if ($this->option('refresh')) $deliveries=collect([app(\App\Services\TwilioTrial::class)->refresh($deliveries->first())]);
        $this->table(['ID','Evento','Estado','Referencia Twilio','Código de error'],
            $deliveries->map(fn($d)=>[$d->id,$d->evento,$d->estado,$d->referencia ?? '—',$d->codigo_error ?? '—'])->all());
        return 0;
    } catch (\Throwable $error) {
        $this->error('No se pudo verificar el estado. Revisá la configuración y los logs de Twilio. No se reenvió ningún mensaje.');
        return 1;
    }
})->purpose('Ver envíos trial sin exponer teléfonos, tokens o contenido');

Artisan::command('twilio:dispatch-pending', function () {
    if (!app(\App\Services\TwilioTrial::class)->configuration()['listo']) return;
    \App\Models\EnvioWhatsappPrueba::where('estado','pendiente')->where('created_at','<',now()->subMinutes(2))
        ->limit(20)->get()->each(function ($delivery) {
            \App\Jobs\SendTrialWhatsapp::dispatch($delivery->id);
            \App\Models\EnvioWhatsappPrueba::whereKey($delivery->id)->where('estado','pendiente')->update(['estado'=>'encolado']);
        });
})->purpose('Recuperar solo pruebas aún no iniciadas; nunca reintenta envíos ambiguos');
Schedule::command('twilio:dispatch-pending')->everyMinute()->withoutOverlapping();

Artisan::command('adams:sandbox-check {--api : Consultar un documento inexistente sin crear una deuda}', function () {
    $gateway=app(\App\Services\AdamsPaySandbox::class);
    $state=$gateway->configuration();
    $state['clave_configurada']=(bool)config('services.adamspay.sandbox.api_key');
    $state['secreto_configurado']=(bool)config('services.adamspay.sandbox.app_secret');
    if($this->option('api'))$state['diagnostico_api']=$gateway->probe();
    $this->line(json_encode($state,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE));
})->purpose('Comprobar configuración AdamsPay de pruebas sin revelar secretos');

Artisan::command('emails:dispatch-pending', function () {
    \App\Models\EnvioCorreo::where('estado','pendiente')->where('created_at','<',now()->subMinutes(2))
        ->limit(100)->get()->each(function ($delivery) {
            \App\Jobs\SendEmail::dispatch($delivery->id);
            \App\Models\EnvioCorreo::whereKey($delivery->id)->where('estado','pendiente')->whereNull('enviado_en')->update(['estado'=>'encolado']);
        });
})->purpose('Recuperar correos pendientes de encolado');
Schedule::command('emails:dispatch-pending')->everyMinute()->withoutOverlapping();
Schedule::command('sanctum:prune-expired --hours=24')->daily();
Schedule::command('auth:clear-resets')->daily();

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');
