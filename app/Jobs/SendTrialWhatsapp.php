<?php

namespace App\Jobs;

use App\Services\TwilioTrial;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

class SendTrialWhatsapp implements ShouldQueue
{
    use Queueable;

    // No automatic retry of POST: a timeout can mean Twilio already accepted it.
    public int $tries = 1;
    public int $timeout = 40;
    public function __construct(public int $deliveryId) {}
    public function handle(TwilioTrial $twilio): void { $twilio->send($this->deliveryId); }
    public function failed(?Throwable $exception): void
    {
        \App\Models\EnvioWhatsappPrueba::whereKey($this->deliveryId)->where('estado','enviando')
            ->update(['estado'=>'indeterminado','codigo_error'=>'worker_interrumpido']);
    }
}
