<?php

namespace Tests\Feature;

use App\Models\{EnvioCorreo,User};
use App\Services\AccountEmails;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class DemoDeploymentTest extends TestCase
{
    use RefreshDatabase;

    public function test_demo_cors_allows_only_configured_public_and_local_origins(): void
    {
        config(['cors.allowed_origins'=>['https://www.incidentclicpy.info','http://localhost:5173']]);
        foreach (['https://www.incidentclicpy.info','http://localhost:5173'] as $origin) {
            $this->withHeaders(['Origin'=>$origin,'Access-Control-Request-Method'=>'POST'])
                ->options('/api/auth/login')->assertNoContent()
                ->assertHeader('Access-Control-Allow-Origin',$origin);
        }
        $this->withHeaders(['Origin'=>'https://untrusted.example.test','Access-Control-Request-Method'=>'POST'])
            ->options('/api/auth/login')->assertHeaderMissing('Access-Control-Allow-Origin');
    }

    public function test_new_invitation_and_account_emails_use_the_www_hostname(): void
    {
        $this->seed();
        Queue::fake();
        config(['app.frontend_url'=>'https://www.incidentclicpy.info']);
        $admin=User::where('email','admin@gestionincidencias.test')->firstOrFail();
        Sanctum::actingAs($admin);
        $response=$this->postJson('/api/invitaciones',['entrega'=>'correo','email'=>'public-demo@example.test','departamento'=>'3B'])
            ->assertCreated();
        $this->assertStringStartsWith('https://www.incidentclicpy.info/registro#codigo=',$response->json('url'));
        $invitationMail=EnvioCorreo::where('invitacion_id',$response->json('invitacion.id_invitacion'))->firstOrFail();
        $this->assertSame($response->json('url'),$invitationMail->contenido['url']);

        app(AccountEmails::class)->reset($admin,'test-only-recovery-token');
        $reset=EnvioCorreo::where('destinatario',$admin->email)->latest('id')->firstOrFail();
        $this->assertStringStartsWith('https://www.incidentclicpy.info/restablecer-contrasena#',$reset->contenido['url']);
        app(AccountEmails::class)->verification($admin);
        $verification=EnvioCorreo::where('destinatario',$admin->email)->latest('id')->firstOrFail();
        $this->assertStringStartsWith('https://www.incidentclicpy.info/verificar-correo#',$verification->contenido['url']);
    }
}
