<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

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
