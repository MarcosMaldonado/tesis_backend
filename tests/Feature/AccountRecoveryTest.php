<?php

namespace Tests\Feature;

use App\Jobs\SendEmail;
use App\Models\{EnvioCorreo, User};
use App\Services\AuditService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB, Hash, Http, Password, Queue};
use Laravel\Sanctum\Sanctum;
use Mockery\MockInterface;
use Tests\TestCase;

class AccountRecoveryTest extends TestCase
{
    use RefreshDatabase;
    private User $user;
    protected function setUp(): void
    {
        parent::setUp();$this->seed();Queue::fake();
        $this->user=User::where('email','vecino@gestionincidencias.test')->firstOrFail();
    }

    private function requestReset(): EnvioCorreo
    {
        $this->postJson('/api/auth/forgot-password',['email'=>$this->user->email])->assertOk()->assertJsonMissingPath('token');
        return EnvioCorreo::where('destinatario',$this->user->email)->latest('id')->firstOrFail();
    }

    private function credentials(EnvioCorreo $delivery): array
    {
        parse_str(parse_url($delivery->contenido['url'],PHP_URL_FRAGMENT),$data);
        return [...$data,'password'=>'Nueva2026!','password_confirmation'=>'Nueva2026!'];
    }

    private function verification(): array
    {
        Sanctum::actingAs($this->user);
        $this->postJson('/api/auth/verification-notification')->assertOk();
        $delivery=EnvioCorreo::where('destinatario',$this->user->email)->latest('id')->firstOrFail();
        parse_str(parse_url($delivery->contenido['url'],PHP_URL_FRAGMENT),$fields);
        $this->app['auth']->forgetGuards();
        return [$delivery,$fields,'/api/auth/verificar-correo/'.$fields['id'].'/'.$fields['hash']];
    }

    public function test_recovery_response_does_not_reveal_account_existence_or_disabled_status(): void
    {
        $known=$this->postJson('/api/auth/forgot-password',['email'=>$this->user->email])->assertOk()->json();
        $unknown=$this->postJson('/api/auth/forgot-password',['email'=>'unknown@example.test'])->assertOk()->json();
        $this->user->update(['activo'=>false]);
        $disabled=$this->postJson('/api/auth/forgot-password',['email'=>$this->user->email])->assertOk()->json();
        $this->assertSame($known,$unknown);$this->assertSame($known,$disabled);
        $this->assertSame(1,EnvioCorreo::count());
        $this->assertDatabaseMissing('password_reset_tokens',['email'=>'unknown@example.test']);
    }

    public function test_reset_is_single_use_expires_revokes_sessions_and_verifies_mailbox(): void
    {
        $this->user->createToken('old-session');
        $delivery=$this->requestReset();$data=$this->credentials($delivery);
        $this->assertStringNotContainsString($data['token'],DB::table('password_reset_tokens')->where('email',$this->user->email)->value('token'));
        $this->assertStringNotContainsString($data['token'],DB::table('envios_correo')->where('id',$delivery->id)->value('contenido'));
        $this->postJson('/api/auth/reset-password',[...$data,'token'=>'invalid'])->assertUnprocessable();
        $this->postJson('/api/auth/reset-password',$data)->assertOk()->assertJsonMissingPath('token');
        $this->assertTrue(Hash::check('Nueva2026!',$this->user->fresh()->password_hash));
        $this->assertNotNull($this->user->fresh()->email_verified_at);
        $this->assertFalse($this->user->fresh()->debe_cambiar_password);
        $this->assertSame(0,$this->user->tokens()->count());
        $this->postJson('/api/auth/reset-password',$data)->assertUnprocessable();
        $this->assertDatabaseHas('bitacora_auditorias',['accion'=>'recuperar_password','usuario_id'=>$this->user->id_usuario]);
        $this->assertStringNotContainsString('Nueva2026!',DB::table('bitacora_auditorias')->get()->toJson());
    }

    public function test_expired_reset_and_inactive_account_cannot_change_password(): void
    {
        $delivery=$this->requestReset();$data=$this->credentials($delivery);
        $this->travel(61)->minutes();
        $this->postJson('/api/auth/reset-password',$data)->assertUnprocessable();
        $this->travelBack();$this->user->update(['activo'=>false]);
        $this->postJson('/api/auth/reset-password',$data)->assertUnprocessable();
        $this->assertTrue(Hash::check('Demo2026!',$this->user->fresh()->password_hash));
    }

    public function test_existing_password_and_missing_confirmation_are_rejected_without_consuming_token(): void
    {
        $delivery=$this->requestReset();$data=$this->credentials($delivery);
        $this->postJson('/api/auth/reset-password',[...$data,'password'=>'Demo2026!','password_confirmation'=>'Demo2026!'])->assertUnprocessable();
        $this->postJson('/api/auth/reset-password',[...$data,'password_confirmation'=>'different'])->assertUnprocessable();
        $this->assertTrue(Password::broker()->tokenExists($this->user,$data['token']));
        $this->postJson('/api/auth/reset-password',$data)->assertOk();
    }

    public function test_admin_reset_invalidates_previously_requested_links_and_cancels_queued_mail(): void
    {
        $delivery=$this->requestReset();$data=$this->credentials($delivery);
        Sanctum::actingAs(User::where('email','admin@gestionincidencias.test')->firstOrFail());
        $this->patchJson('/api/usuarios/'.$this->user->id_usuario,['password'=>'AdminNueva2026!','password_confirmation'=>'AdminNueva2026!'])->assertOk();
        $this->postJson('/api/auth/reset-password',$data)->assertUnprocessable();
        Http::fake();(new SendEmail($delivery->id))->handle();Http::assertNothingSent();
        $this->assertSame('cancelado',$delivery->fresh()->estado);
    }

    public function test_verification_requires_authentic_unexpired_link_and_is_idempotent(): void
    {
        [$delivery,$fields,$url]=$this->verification();
        $this->postJson($url,['expires'=>$fields['expires'],'signature'=>str_repeat('a',64)])->assertForbidden();
        $this->assertNull($this->user->fresh()->email_verified_at);
        $this->postJson($url,['expires'=>$fields['expires'],'signature'=>$fields['signature']])->assertOk();
        $verified=$this->user->fresh()->email_verified_at->toIso8601String();
        $this->postJson($url,['expires'=>$fields['expires'],'signature'=>$fields['signature']])->assertOk();
        $this->assertSame($verified,$this->user->fresh()->email_verified_at->toIso8601String());
        $this->assertSame(1,DB::table('bitacora_auditorias')->where('accion','verificar_correo')->count());
        (new SendEmail($delivery->id))->handle();$this->assertSame('cancelado',$delivery->fresh()->estado);
    }

    public function test_verification_expires_and_rejects_changed_email_or_disabled_account(): void
    {
        [, $fields,$url]=$this->verification();
        $body=['expires'=>$fields['expires'],'signature'=>$fields['signature']];
        $this->travel(61)->minutes();$this->postJson($url,$body)->assertForbidden();$this->travelBack();
        $this->user->update(['email'=>'changed@example.test']);$this->postJson($url,$body)->assertUnprocessable();
        $this->user->update(['email'=>'vecino@gestionincidencias.test','activo'=>false]);$this->postJson($url,$body)->assertUnprocessable();
        $this->assertNull($this->user->fresh()->email_verified_at);
    }

    public function test_resend_is_authenticated_throttled_and_does_not_send_for_verified_user(): void
    {
        $this->postJson('/api/auth/verification-notification')->assertUnauthorized();
        Sanctum::actingAs($this->user);
        $this->postJson('/api/auth/verification-notification')->assertOk();
        $this->postJson('/api/auth/verification-notification')->assertOk();
        $this->assertSame(1,EnvioCorreo::count());
        $this->user->update(['email_verified_at'=>now()]);
        $this->postJson('/api/auth/verification-notification')->assertOk();
        $this->assertSame(1,EnvioCorreo::count());
    }

    public function test_sendgrid_reset_email_is_accepted_once_then_sensitive_content_is_removed(): void
    {
        $delivery=$this->requestReset();
        config(['services.sendgrid.enabled'=>true,'services.sendgrid.api_key'=>'test-key']);
        Http::fake(['https://api.sendgrid.com/v3/mail/send'=>Http::response('',202)]);
        (new SendEmail($delivery->id))->handle();(new SendEmail($delivery->id))->handle();
        Http::assertSentCount(1);
        Http::assertSent(fn ($request)=>$request['tracking_settings']['click_tracking']['enable']===false);
        $this->assertSame('enviado',$delivery->fresh()->estado);
        $this->assertArrayNotHasKey('recuperacion_token',$delivery->fresh()->contenido);
    }

    public function test_audit_failure_rolls_back_password_change_and_keeps_recovery_token_usable(): void
    {
        $delivery=$this->requestReset();$data=$this->credentials($delivery);
        $this->user->createToken('session');
        $this->mock(AuditService::class,fn (MockInterface $mock)=>$mock->shouldReceive('record')->andThrow(new \RuntimeException('Audit unavailable')));
        $this->postJson('/api/auth/reset-password',$data)->assertServerError();
        $this->assertTrue(Hash::check('Demo2026!',$this->user->fresh()->password_hash));
        $this->assertTrue(Password::broker()->tokenExists($this->user,$data['token']));
        $this->assertSame(1,$this->user->tokens()->count());
    }
}
