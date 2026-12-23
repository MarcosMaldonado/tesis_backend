<?php

namespace Tests\Feature;

use App\Jobs\SendEmail;
use App\Models\{Archivo, BitacoraAuditoria, Comunidad, EnvioCorreo, Incidencia, Invitacion, Proveedor, User};
use App\Services\AuditService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\{DB, Hash, Http, Queue, Storage};
use Laravel\Sanctum\Sanctum;
use Mockery\MockInterface;
use Tests\TestCase;

class ProfilesCredentialsAuditAndPhotosTest extends TestCase
{
    use RefreshDatabase;
    private User $admin;
    private User $neighbor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        Queue::fake();
        $this->admin = User::where('email','admin@gestionincidencias.test')->firstOrFail();
        $this->neighbor = User::where('email','vecino@gestionincidencias.test')->firstOrFail();
    }

    private function createAccount(array $extra = [])
    {
        Sanctum::actingAs($this->admin);
        return $this->postJson('/api/usuarios',[
            'nombre'=>'Cuenta temporal','email'=>'temporal@example.test',
            'password'=>'Temporal2026!','password_confirmation'=>'Temporal2026!',
            'debe_cambiar_password'=>true,'enviar_acceso_correo'=>true,...$extra,
        ])->assertCreated();
    }

    private function bank(): array
    {
        return ['banco'=>'Banco de pruebas','titular'=>'Proveedor de prueba','documento'=>'8000000-1',
            'numero_cuenta'=>'001-123456789','tipo_cuenta'=>'ahorro','moneda'=>'PYG'];
    }

    public function test_access_email_is_encrypted_then_purged_after_send_and_never_audited(): void
    {
        $response = $this->createAccount()->assertJsonPath('correo_acceso','encolado')->assertJsonPath('debe_cambiar_password',true);
        $response->assertDontSee('Temporal2026!')->assertJsonMissingPath('credencial_version')->assertJsonMissingPath('password_hash');
        $delivery = EnvioCorreo::where('destinatario','temporal@example.test')->firstOrFail();
        $this->assertStringNotContainsString('Temporal2026!',DB::table('envios_correo')->where('id',$delivery->id)->value('contenido'));
        $this->assertStringContainsString('Temporal2026!',$delivery->contenido['mensaje']);
        $this->assertStringNotContainsString('Temporal2026!',BitacoraAuditoria::latest('id_bitacora')->first()->toJson());
        config(['services.sendgrid.enabled'=>true,'services.sendgrid.api_key'=>'test-key']);
        Http::fake(['https://api.sendgrid.com/v3/mail/send'=>Http::response('',202)]);
        (new SendEmail($delivery->id))->handle();
        (new SendEmail($delivery->id))->handle();
        Http::assertSentCount(1);
        $this->assertSame('enviado',$delivery->fresh()->estado);
        $this->assertStringNotContainsString('Temporal2026!',$delivery->fresh()->toJson());
        $this->assertArrayNotHasKey('credencial_usuario_id',$delivery->fresh()->contenido);
    }

    public function test_first_login_is_blocked_until_password_change_and_tokens_are_rotated(): void
    {
        $id = $this->createAccount()->json('id_usuario');
        $this->app['auth']->forgetGuards();
        $login = $this->postJson('/api/auth/login',['email'=>'temporal@example.test','password'=>'Temporal2026!'])->assertOk();
        $this->withToken($login->json('token'));
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/auth/me')->assertOk()->assertJsonPath('debe_cambiar_password',true);
        $this->getJson('/api/incidencias')->assertForbidden()->assertJsonPath('code','PASSWORD_CHANGE_REQUIRED');
        $this->postJson('/api/incidencias',['titulo'=>'No autorizado'])->assertForbidden();
        $this->postJson('/api/auth/cambiar-password',['password_actual'=>'Incorrecta','password'=>'Nueva2026!', 'password_confirmation'=>'Nueva2026!'])->assertUnprocessable();
        $this->postJson('/api/auth/cambiar-password',['password_actual'=>'Temporal2026!','password'=>'Temporal2026!', 'password_confirmation'=>'Temporal2026!'])->assertUnprocessable();
        $change = $this->postJson('/api/auth/cambiar-password',['password_actual'=>'Temporal2026!','password'=>'Nueva2026!', 'password_confirmation'=>'Nueva2026!'])->assertOk()->assertJsonPath('user.debe_cambiar_password',false);
        $this->assertTrue(Hash::check('Nueva2026!',User::findOrFail($id)->password_hash));
        $this->assertNotSame($login->json('token'),$change->json('token'));
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/incidencias')->assertUnauthorized();
        $this->withToken($change->json('token'));
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/incidencias')->assertOk();
    }

    public function test_manual_password_can_be_created_without_mandatory_change_or_email(): void
    {
        $id = $this->createAccount(['debe_cambiar_password'=>false,'enviar_acceso_correo'=>false])->assertJsonPath('debe_cambiar_password',false)->json('id_usuario');
        $this->assertSame(0,EnvioCorreo::where('destinatario','temporal@example.test')->count());
        $this->assertTrue(Hash::check('Temporal2026!',User::findOrFail($id)->password_hash));
    }

    public function test_reset_revokes_tokens_and_cancels_obsolete_credential_emails(): void
    {
        $id = $this->createAccount()->json('id_usuario');
        $user = User::findOrFail($id);
        $user->createToken('old-session');
        $first = EnvioCorreo::where('destinatario',$user->email)->firstOrFail();
        $this->patchJson('/api/usuarios/'.$id,['password'=>'Otra2026!','password_confirmation'=>'Otra2026!','enviar_acceso_correo'=>true])->assertOk();
        $this->assertSame(0,$user->tokens()->count());
        config(['services.sendgrid.enabled'=>true,'services.sendgrid.api_key'=>'test-key']);
        Http::fake(['https://api.sendgrid.com/v3/mail/send'=>Http::response('',202)]);
        (new SendEmail($first->id))->handle();
        Http::assertNothingSent();
        $this->assertSame('cancelado',$first->fresh()->estado);
        $second = EnvioCorreo::where('destinatario',$user->email)->latest('id')->firstOrFail();
        (new SendEmail($second->id))->handle();
        Http::assertSentCount(1);
        $this->assertTrue($user->fresh()->debe_cambiar_password);
    }

    public function test_profile_edit_without_password_does_not_send_an_access_email(): void
    {
        Sanctum::actingAs($this->admin);
        $this->patchJson('/api/usuarios/'.$this->neighbor->id_usuario,['telefono'=>'123456'])->assertOk()->assertJsonPath('correo_acceso',null);
        $this->assertSame(0,EnvioCorreo::count());
        $this->patchJson('/api/usuarios/'.$this->neighbor->id_usuario,['enviar_acceso_correo'=>true])->assertUnprocessable();
    }

    public function test_invitation_revoke_and_delete_are_distinct_and_delete_invalidates_code(): void
    {
        Sanctum::actingAs($this->admin);
        $invite = $this->postJson('/api/invitaciones',['email'=>'invitacion@example.test'])->assertCreated()->json();
        $id = $invite['invitacion']['id_invitacion'];
        $this->patchJson('/api/invitaciones/'.$id.'/revocar')->assertNoContent();
        $this->getJson('/api/invitaciones')->assertJsonCount(1,'data');
        $this->deleteJson('/api/invitaciones/'.$id)->assertNoContent();
        $this->getJson('/api/invitaciones')->assertJsonCount(0,'data');
        $this->assertSoftDeleted('invitaciones',['id_invitacion'=>$id]);
        $this->postJson('/api/invitaciones/validar',['codigo'=>$invite['codigo']])->assertUnprocessable();
        $delivery = EnvioCorreo::where('invitacion_id',$id)->firstOrFail();
        (new SendEmail($delivery->id))->handle();
        $this->assertSame('cancelado',$delivery->fresh()->estado);
    }

    public function test_used_invitation_can_be_archived_without_deleting_the_registered_user(): void
    {
        Sanctum::actingAs($this->admin);
        $invite = Invitacion::create(['creador_id'=>$this->admin->id_usuario,'comunidad_id'=>$this->admin->comunidad_id,
            'codigo_hash'=>hash('sha256','used-code'),'vence_en'=>now()->addDay(),'usada_en'=>now(),'usuario_id'=>$this->neighbor->id_usuario]);
        $this->patchJson('/api/invitaciones/'.$invite->id_invitacion.'/revocar')->assertUnprocessable();
        $this->deleteJson('/api/invitaciones/'.$invite->id_invitacion)->assertNoContent();
        $this->assertNotNull($this->neighbor->fresh());
        $this->assertNotNull(Invitacion::withTrashed()->find($invite->id_invitacion)->usuario_id);
    }

    public function test_an_admin_cannot_delete_an_invitation_of_another_building(): void
    {
        $other = Comunidad::create(['nombre'=>'Otra','direccion'=>'Calle','ciudad'=>'Asunción']);
        $invite = Invitacion::create(['creador_id'=>$this->admin->id_usuario,'comunidad_id'=>$other->id_comunidad,
            'codigo_hash'=>hash('sha256','foreign-code'),'vence_en'=>now()->addDay()]);
        Sanctum::actingAs($this->admin);
        $this->deleteJson('/api/invitaciones/'.$invite->id_invitacion)->assertForbidden();
        $this->assertNotNull($invite->fresh());
    }

    public function test_bank_details_are_encrypted_and_only_exposed_in_the_manager_profile(): void
    {
        Sanctum::actingAs($this->admin);
        $provider = Proveedor::firstOrFail();
        $this->patchJson('/api/proveedores/'.$provider->id_proveedor,['datos_bancarios'=>$this->bank()])->assertOk()->assertJsonPath('datos_bancarios.numero_cuenta','001-123456789');
        $raw = DB::table('proveedores')->where('id_proveedor',$provider->id_proveedor)->value('datos_bancarios');
        $this->assertStringNotContainsString('001-123456789',$raw);
        $this->getJson('/api/proveedores')->assertOk()->assertDontSee('001-123456789')->assertJsonMissingPath('data.0.datos_bancarios');
        $this->getJson('/api/incidencias')->assertOk()->assertDontSee('001-123456789');
        $this->getJson('/api/proveedores/'.$provider->id_proveedor)->assertOk()->assertJsonPath('datos_bancarios.banco','Banco de pruebas');
        $this->getJson('/api/auditoria')->assertOk()->assertDontSee('001-123456789');
        Sanctum::actingAs($this->neighbor);
        $this->getJson('/api/proveedores/'.$provider->id_proveedor)->assertForbidden();
        $this->patchJson('/api/proveedores/'.$provider->id_proveedor,['datos_bancarios'=>null])->assertForbidden();
    }

    public function test_incomplete_bank_information_is_rejected_and_bank_data_can_be_removed(): void
    {
        Sanctum::actingAs($this->admin);
        $provider = Proveedor::firstOrFail();
        $this->patchJson('/api/proveedores/'.$provider->id_proveedor,['datos_bancarios'=>['numero_cuenta'=>'123']])->assertUnprocessable();
        $this->patchJson('/api/proveedores/'.$provider->id_proveedor,['datos_bancarios'=>$this->bank()])->assertOk();
        $this->patchJson('/api/proveedores/'.$provider->id_proveedor,['datos_bancarios'=>null])->assertOk()->assertJsonPath('datos_bancarios',null);
        $this->assertNull($provider->fresh()->datos_bancarios);
    }

    public function test_audit_is_scoped_filtered_and_never_exposes_raw_sensitive_snapshots(): void
    {
        $other = Comunidad::create(['nombre'=>'Otra','direccion'=>'Calle','ciudad'=>'Asunción']);
        foreach ([$this->admin->comunidad_id,$other->id_comunidad] as $community) {
            BitacoraAuditoria::create(['usuario_id'=>$this->admin->id_usuario,'comunidad_id'=>$community,'accion'=>'actualizar','entidad'=>'usuario','entidad_id'=>$this->neighbor->id_usuario,
                'datos_nuevos'=>['password'=>'NEVER-EXPOSE','datos_bancarios'=>['numero_cuenta'=>'secret-bank'],'activo'=>false]]);
        }
        Sanctum::actingAs($this->admin);
        $this->getJson('/api/auditoria')->assertOk()->assertJsonCount(1,'data')->assertDontSee('NEVER-EXPOSE')->assertDontSee('secret-bank')->assertJsonMissingPath('data.0.datos_nuevos');
        $this->getJson('/api/auditoria?entidad=pago')->assertOk()->assertJsonCount(0,'data');
        $this->getJson('/api/auditoria?hasta='.now()->toDateString())->assertOk();
        $this->getJson('/api/auditoria?desde=2026-12-31&hasta=2026-01-01')->assertUnprocessable();
        Sanctum::actingAs(User::where('email','super@gestionincidencias.test')->firstOrFail());
        $this->getJson('/api/auditoria')->assertOk()->assertJsonCount(2,'data');
        Sanctum::actingAs($this->neighbor);
        $this->getJson('/api/auditoria')->assertForbidden();
    }

    public function test_existing_incident_accepts_real_photos_and_keeps_them_private(): void
    {
        Storage::fake('local');config(['filesystems.default'=>'local']);
        $incident = Incidencia::where('vecino_id',$this->neighbor->id_usuario)->where('estado_actual','!=','cerrado')->firstOrFail();
        Sanctum::actingAs($this->neighbor);
        $response = $this->post('/api/incidencias/'.$incident->id_incidencia.'/fotos',[
            'archivos'=>[UploadedFile::fake()->image('evidencia.jpg')],
        ],['Accept'=>'application/json'])->assertOk()->assertJsonCount(1,'archivos')->assertJsonPath('archivos.0.tipo_archivo','image/jpeg');
        $file = Archivo::findOrFail($response->json('archivos.0.id_archivo'));
        Storage::disk('local')->assertExists($file->ruta);
        $this->get('/api/archivos/'.$file->id_archivo.'/descargar',['Accept'=>'application/json'])->assertOk()->assertHeader('Content-Type','image/jpeg');
        $other = Comunidad::create(['nombre'=>'Otra','direccion'=>'Calle','ciudad'=>'Asunción']);
        $this->neighbor->update(['comunidad_id'=>$other->id_comunidad]);
        Sanctum::actingAs($this->neighbor->fresh());
        $this->get('/api/archivos/'.$file->id_archivo.'/descargar',['Accept'=>'application/json'])->assertForbidden();
        $this->post('/api/incidencias/'.$incident->id_incidencia.'/fotos',['archivos'=>[UploadedFile::fake()->image('ajena.jpg')]],['Accept'=>'application/json'])->assertForbidden();
    }

    public function test_photo_upload_checks_format_total_limit_and_closed_state(): void
    {
        Storage::fake('local');config(['filesystems.default'=>'local']);
        Sanctum::actingAs($this->admin);
        $incident = Incidencia::where('estado_actual','pendiente')->firstOrFail();
        $url = '/api/incidencias/'.$incident->id_incidencia.'/fotos';
        $this->post($url,['archivos'=>[UploadedFile::fake()->create('no-photo.pdf',10,'application/pdf')]],['Accept'=>'application/json'])->assertUnprocessable();
        $this->post($url,['archivos'=>[UploadedFile::fake()->image('large.jpg')->size(5121)]],['Accept'=>'application/json'])->assertUnprocessable();
        $this->post($url,['archivos'=>array_map(fn ($n)=>UploadedFile::fake()->image('foto'.$n.'.png'),range(1,5))],['Accept'=>'application/json'])->assertOk()->assertJsonCount(5,'archivos');
        $this->post($url,['archivos'=>[UploadedFile::fake()->image('sixth.jpg')]],['Accept'=>'application/json'])->assertUnprocessable();
        $incident->update(['estado_actual'=>'cerrado']);
        $this->post($url,['archivos'=>[UploadedFile::fake()->image('closed.jpg')]],['Accept'=>'application/json'])->assertUnprocessable();
        $this->assertSame(5,$incident->archivos()->count());
    }

    public function test_failed_photo_audit_rolls_back_metadata_and_removes_uploaded_objects(): void
    {
        Storage::fake('local');config(['filesystems.default'=>'local']);
        Sanctum::actingAs($this->admin);
        $incident = Incidencia::where('estado_actual','pendiente')->firstOrFail();
        $this->mock(AuditService::class,fn (MockInterface $mock)=>$mock->shouldReceive('record')->andThrow(new \RuntimeException('Audit unavailable')));
        $this->post('/api/incidencias/'.$incident->id_incidencia.'/fotos',['archivos'=>[UploadedFile::fake()->image('rollback.jpg')]],['Accept'=>'application/json'])->assertServerError();
        $this->assertSame(0,$incident->archivos()->count());
        $this->assertSame([],Storage::disk('local')->allFiles());
    }
}
