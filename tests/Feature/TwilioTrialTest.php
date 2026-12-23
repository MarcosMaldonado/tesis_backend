<?php

namespace Tests\Feature;

use App\Jobs\{SendEmail, SendTrialWhatsapp};
use App\Models\{EnvioCorreo, EnvioWhatsappPrueba, HistorialEstado, Incidencia, User};
use App\Services\{IncidentNotifications, TwilioTrial};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\{DB, Http, Queue};
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TwilioTrialTest extends TestCase
{
    use RefreshDatabase;
    private User $neighbor;
    private Incidencia $incident;

    protected function setUp(): void
    {
        parent::setUp();$this->seed();Queue::fake();Http::preventStrayRequests();
        $this->neighbor=User::where('email','vecino@gestionincidencias.test')->firstOrFail();
        $this->incident=Incidencia::where('vecino_id',$this->neighbor->id_usuario)->firstOrFail();
    }

    private function enable(array $extra=[]): TwilioTrial
    {
        config(['services.twilio_trial'=>[
            'enabled'=>true,'account_sid'=>'AC'.str_repeat('1',32),'auth_token'=>str_repeat('2',32),
            'from'=>'whatsapp:+15550000001','to'=>'+595981000001','content_sid'=>'HX'.str_repeat('3',32),
            'consent'=>true,'events_enabled'=>false,'user_id'=>null,...$extra,
        ]]);
        return app(TwilioTrial::class);
    }

    private function accepted(): array { return ['sid'=>'SM'.str_repeat('4',32),'status'=>'queued']; }

    public function test_disabled_integration_and_check_command_never_send_or_expose_secrets(): void
    {
        $service=$this->enable(['enabled'=>false]);
        $this->assertFalse($service->configuration()['listo']);
        $this->artisan('twilio:trial-check')->expectsOutputToContain('false')->assertSuccessful();
        $this->artisan('twilio:trial-send')->expectsOutputToContain('No se envió ningún mensaje')->assertSuccessful();
        $this->artisan('twilio:trial-send --send')->assertFailed();
        $json=json_encode($service->configuration());
        foreach ([str_repeat('2',32),'+595981000001','HX'.str_repeat('3',32)] as $value) $this->assertStringNotContainsString($value,$json);
        $this->assertDatabaseCount('envios_whatsapp_prueba',0);Http::assertNothingSent();
    }

    public function test_missing_invalid_configuration_and_unconfirmed_consent_cannot_enqueue(): void
    {
        foreach (['account_sid'=>'bad','auth_token'=>'','from'=>'https://invalid.test','to'=>'0981000001','content_sid'=>'bad','consent'=>false] as $key=>$value) {
            $service=$this->enable([$key=>$value]);
            $this->assertFalse($service->configuration()['listo']);
            try { $service->queueManual();$this->fail('Invalid configuration queued'); } catch (\RuntimeException $expected) {}
        }
        $this->assertDatabaseCount('envios_whatsapp_prueba',0);Http::assertNothingSent();
    }

    public function test_template_only_payload_encrypted_destination_and_duplicate_job_is_not_resent(): void
    {
        $service=$this->enable();Http::fake(['api.twilio.com/*'=>Http::response($this->accepted(),201)]);
        $delivery=$service->queueManual();
        Queue::assertPushed(SendTrialWhatsapp::class,1);
        $raw=DB::table('envios_whatsapp_prueba')->where('id',$delivery->id)->value('destinatario');
        $this->assertStringNotContainsString('+595981000001',$raw);
        $this->assertArrayNotHasKey('destinatario',$delivery->toArray());
        $service->send($delivery->id);$service->send($delivery->id);
        Http::assertSentCount(1);
        Http::assertSent(function ($request) {
            $this->assertSame(['From','To','ContentSid'],array_keys($request->data()));
            return $request->method()==='POST' && str_starts_with($request->url(),'https://api.twilio.com/2010-04-01/Accounts/AC')
                && $request['To']==='whatsapp:+595981000001' && $request['ContentSid']==='HX'.str_repeat('3',32)
                && $request->hasHeader('Authorization','Basic '.base64_encode('AC'.str_repeat('1',32).':'.str_repeat('2',32)));
        });
        $this->assertSame('queued',$delivery->fresh()->estado);
    }

    public function test_queued_delivery_is_cancelled_when_destination_template_consent_or_enabled_changes(): void
    {
        foreach (['to'=>'+595981000002','content_sid'=>'HX'.str_repeat('5',32),'consent'=>false,'enabled'=>false] as $key=>$value) {
            $service=$this->enable();$delivery=$service->queueManual();
            config(['services.twilio_trial.'.$key=>$value]);$service->send($delivery->id);
            $this->assertSame('cancelado',$delivery->fresh()->estado);
        }
        Http::assertNothingSent();
    }

    public function test_provider_rejection_is_sanitized_and_timeout_is_never_automatically_reposted(): void
    {
        $service=$this->enable();
        Http::fake(['api.twilio.com/*'=>Http::response(['code'=>63015,'message'=>'secret-phone-and-token'],400)]);
        $rejected=$service->queueManual();$service->send($rejected->id);
        $this->assertSame('fallido',$rejected->fresh()->estado);$this->assertSame('63015',$rejected->fresh()->codigo_error);
        $this->assertStringNotContainsString('secret-phone-and-token',json_encode($rejected->fresh()));
        Http::fake(fn()=>throw new ConnectionException('sensitive request info'));
        $ambiguous=$service->queueManual();$service->send($ambiguous->id);$service->send($ambiguous->id);
        $this->assertSame('indeterminado',$ambiguous->fresh()->estado);
        $this->assertSame('conexion_o_respuesta_no_confirmada',$ambiguous->fresh()->codigo_error);
    }

    public function test_status_is_verified_from_twilio_without_posting_again(): void
    {
        $service=$this->enable();
        Http::fakeSequence()->push($this->accepted(),201)
            ->push([...$this->accepted(),'status'=>'delivered','account_sid'=>config('services.twilio_trial.account_sid'),'to'=>'whatsapp:+595981000001'],200)
            ->push([...$this->accepted(),'status'=>'read','account_sid'=>config('services.twilio_trial.account_sid'),'to'=>'whatsapp:+595981000002'],200);
        $delivery=$service->queueManual();$service->send($delivery->id);
        $this->assertSame('delivered',$service->refresh($delivery->fresh())->estado);
        Http::assertSentCount(2);Http::assertSent(fn($request)=>$request->method()==='GET');
        try { $service->refresh($delivery->fresh());$this->fail('Incorrect destination was accepted'); } catch (\RuntimeException $expected) {}
        $this->assertSame('delivered',$delivery->fresh()->estado);
    }

    public function test_events_need_opt_in_exact_user_and_phone_and_are_deduplicated_per_history(): void
    {
        $service=$this->enable(['events_enabled'=>true,'user_id'=>$this->neighbor->id_usuario]);
        $service->queueIncident($this->incident,'creada');$this->assertDatabaseCount('envios_whatsapp_prueba',0);
        $this->neighbor->update(['telefono'=>'+595 981 000001']);
        $service->queueIncident($this->incident,'creada');$service->queueIncident($this->incident,'creada');
        $this->assertDatabaseCount('envios_whatsapp_prueba',1);
        config(['services.twilio_trial.user_id'=>$this->neighbor->id_usuario+100]);
        $service->queueIncident($this->incident,'actualizada');$this->assertDatabaseCount('envios_whatsapp_prueba',1);
        config(['services.twilio_trial.user_id'=>$this->neighbor->id_usuario]);
        $history=HistorialEstado::create(['incidencia_id'=>$this->incident->id_incidencia,'usuario_id'=>$this->neighbor->id_usuario,
            'estado_anterior'=>'asignado','estado_nuevo'=>'en_proceso']);
        $service->queueIncident($this->incident,'actualizada');$service->queueIncident($this->incident,'actualizada');
        $this->assertDatabaseCount('envios_whatsapp_prueba',2);Queue::assertPushed(SendTrialWhatsapp::class,2);
        $this->neighbor->update(['telefono'=>'+595981000002']);
        $delivery=EnvioWhatsappPrueba::first();$service->send($delivery->id);
        $this->assertSame('cancelado',$delivery->fresh()->estado);Http::assertNothingSent();
    }

    public function test_trial_accepts_mm_message_identifiers_and_refreshes_them_without_resending(): void
    {
        $service=$this->enable();$sid='MM'.str_repeat('6',32);
        Http::fakeSequence()->push(['sid'=>$sid,'status'=>'queued'],201)
            ->push(['sid'=>$sid,'status'=>'read','account_sid'=>config('services.twilio_trial.account_sid'),
                'to'=>'whatsapp:+595981000001'],200);
        $delivery=$service->queueManual();$service->send($delivery->id);$service->send($delivery->id);
        $this->assertSame($sid,$delivery->fresh()->referencia);
        $this->assertSame('queued',$delivery->fresh()->estado);
        $this->assertSame('read',$service->refresh($delivery->fresh())->estado);
        Http::assertSentCount(2);
        $requests=Http::recorded();
        $this->assertSame('POST',$requests[0][0]->method());
        $this->assertSame('GET',$requests[1][0]->method());
        $this->assertStringContainsString('/Messages/'.$sid.'.json',$requests[1][0]->url());
    }

    public function test_failed_transaction_does_not_leave_delivery_or_dispatch_a_job(): void
    {
        $service=$this->enable();
        try { DB::transaction(function () use ($service) { $service->queueManual();throw new \RuntimeException('rollback'); }); }
        catch (\RuntimeException $expected) {}
        $this->assertDatabaseCount('envios_whatsapp_prueba',0);Queue::assertNotPushed(SendTrialWhatsapp::class);
    }

    public function test_trial_safety_limit_allows_at_most_ten_submissions_in_24_hours(): void
    {
        $service=$this->enable();$count=0;
        Http::fake(function () use (&$count) { $count++;return Http::response(['sid'=>'SM'.str_pad(dechex($count),32,'0',STR_PAD_LEFT),'status'=>'queued'],201); });
        for ($i=0;$i<11;$i++) { $delivery=$service->queueManual();$service->send($delivery->id); }
        Http::assertSentCount(10);$this->assertSame('limite_prueba_24h',$delivery->fresh()->codigo_error);
    }

    public function test_creation_sends_author_full_email_link_even_when_whatsapp_is_disabled(): void
    {
        Sanctum::actingAs($this->neighbor);
        $response=$this->postJson('/api/incidencias',['titulo'=>'Portón dañado','descripcion'=>'Aviso completo','prioridad'=>'media'])->assertCreated();
        $email=EnvioCorreo::where('destinatario',$this->neighbor->email)->latest('id')->firstOrFail();
        $this->assertStringContainsString('Hola '.$this->neighbor->nombre,$email->contenido['mensaje']);
        $this->assertStringContainsString('Portón dañado',$email->contenido['mensaje']);
        $this->assertStringContainsString('creada correctamente',$email->contenido['mensaje']);
        $this->assertSame(rtrim(config('app.frontend_url'),'/').'/incidencias/'.$response->json('id_incidencia'),$email->contenido['url']);
        Queue::assertPushed(SendEmail::class);Queue::assertNotPushed(SendTrialWhatsapp::class);Http::assertNothingSent();
    }

    public function test_full_status_and_assignment_emails_continue_after_whatsapp_rejection(): void
    {
        $service=$this->enable(['events_enabled'=>true,'user_id'=>$this->neighbor->id_usuario]);
        $this->neighbor->update(['telefono'=>'+595981000001']);
        app(IncidentNotifications::class)->notify($this->incident,'asignada');
        Http::fake(['api.twilio.com/*'=>Http::response(['code'=>63015],400)]);
        $service->send(EnvioWhatsappPrueba::firstOrFail()->id);
        $email=EnvioCorreo::where('destinatario',$this->neighbor->email)->latest('id')->firstOrFail();
        $this->assertStringContainsString('Se asignó el proveedor',$email->contenido['mensaje']);
        $this->assertStringContainsString('/incidencias/',$email->contenido['url']);
        HistorialEstado::create(['incidencia_id'=>$this->incident->id_incidencia,'usuario_id'=>$this->neighbor->id_usuario,
            'estado_anterior'=>'pendiente','estado_nuevo'=>'en_proceso','fecha_cambio'=>now()->addMinute()]);
        $this->incident->update(['estado_actual'=>'en_proceso']);
        app(IncidentNotifications::class)->notify($this->incident,'actualizada');
        $latest=EnvioCorreo::where('destinatario',$this->neighbor->email)->latest('id')->firstOrFail();
        $this->assertStringContainsString('cambió de Pendiente a En proceso',$latest->contenido['mensaje']);
        $this->assertSame('fallido',EnvioWhatsappPrueba::first()->estado);
    }

    public function test_incident_mail_is_not_sent_to_a_deleted_or_moved_recipient(): void
    {
        app(IncidentNotifications::class)->notify($this->incident,'actualizada');
        $email=EnvioCorreo::where('destinatario',$this->neighbor->email)->latest('id')->firstOrFail();
        $this->neighbor->delete();(new SendEmail($email->id))->handle();
        $this->assertSame('cancelado',$email->fresh()->estado);Http::assertNothingSent();
    }
}
