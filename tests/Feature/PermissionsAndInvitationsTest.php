<?php

namespace Tests\Feature;

use App\Jobs\SendEmail;
use App\Models\{BitacoraAuditoria, Comunidad, EnvioCorreo, HistorialEstado, Incidencia, Invitacion, Notificacion, Pago, Proveedor, Role, User};
use App\Services\AuditService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB, Http, Queue, Storage};
use Illuminate\Http\UploadedFile;
use Laravel\Sanctum\Sanctum;
use Mockery\MockInterface;
use Tests\TestCase;

class PermissionsAndInvitationsTest extends TestCase
{
    use RefreshDatabase;
    private User $admin;
    private User $neighbor;
    private User $super;
    private Comunidad $other;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        Queue::fake();
        $this->admin = User::where('email','admin@gestionincidencias.test')->firstOrFail();
        $this->neighbor = User::where('email','vecino@gestionincidencias.test')->firstOrFail();
        $this->super = User::where('email','super@gestionincidencias.test')->firstOrFail();
        $this->other = Comunidad::create(['nombre'=>'Otro edificio','direccion'=>'Otra dirección','ciudad'=>'Asunción']);
    }

    private function foreignIncident(): Incidencia
    {
        $author = User::create(['nombre'=>'Vecino externo','email'=>'externo@example.test','password_hash'=>'Test2026!',
            'rol_id'=>$this->neighbor->rol_id,'comunidad_id'=>$this->other->id_comunidad]);
        return Incidencia::create(['titulo'=>'Ajena','descripcion'=>'Otra comunidad','prioridad'=>'media',
            'comunidad_id'=>$this->other->id_comunidad,'vecino_id'=>$author->id_usuario]);
    }

    private function invitation(array $extra = []): array
    {
        Sanctum::actingAs($this->admin);
        return $this->postJson('/api/invitaciones', ['departamento'=>'3B',...$extra])->assertCreated()->json();
    }

    private function registration(string $code, array $extra = []): array
    {
        return ['codigo'=>$code,'nombre'=>'Nueva vecina','email'=>'nueva@example.test',
            'password'=>'Vecina2026!','password_confirmation'=>'Vecina2026!',...$extra];
    }

    public function test_foreign_state_change_is_rejected_without_side_effects(): void
    {
        $incident = $this->foreignIncident();
        $counts = [HistorialEstado::count(),BitacoraAuditoria::count(),EnvioCorreo::count()];
        Sanctum::actingAs($this->admin);
        $this->patchJson("/api/incidencias/{$incident->id_incidencia}/estado",['estado'=>'resuelto','estado_anterior'=>'pendiente','comentario'=>'Intento ajeno'])->assertForbidden();
        $this->assertSame('pendiente',$incident->fresh()->estado_actual);
        $this->assertSame($counts,[HistorialEstado::count(),BitacoraAuditoria::count(),EnvioCorreo::count()]);
    }

    public function test_foreign_community_cannot_be_read_or_updated_by_admin(): void
    {
        Sanctum::actingAs($this->admin);
        $this->getJson('/api/comunidades')->assertOk()->assertJsonCount(1,'data');
        $this->getJson('/api/comunidades/'.$this->other->id_comunidad)->assertForbidden();
        $this->patchJson('/api/comunidades/'.$this->other->id_comunidad,['nombre'=>'Cambio'])->assertForbidden();
        $this->postJson('/api/comunidades',['nombre'=>'No permitido','direccion'=>'x','ciudad'=>'x'])->assertForbidden();
    }

    public function test_registration_requires_an_invitation_and_ignores_no_membership_override(): void
    {
        $invite = $this->invitation();
        $this->postJson('/api/auth/register',$this->registration($invite['codigo'],['comunidad_id'=>$this->other->id_comunidad]))->assertUnprocessable();
        $this->postJson('/api/auth/register',$this->registration('inexistente'))->assertUnprocessable();
        $this->assertDatabaseMissing('usuarios',['email'=>'nueva@example.test']);
    }

    public function test_invitation_binds_building_unit_and_resident_role_once(): void
    {
        $invite = $this->invitation();
        $this->postJson('/api/invitaciones/validar',['codigo'=>$invite['codigo']])->assertOk()->assertJsonPath('departamento','3B');
        $response = $this->postJson('/api/auth/register',$this->registration($invite['codigo']))->assertCreated()
            ->assertJsonPath('user.comunidad_id',$this->admin->comunidad_id)->assertJsonPath('user.departamento','3B')
            ->assertJsonPath('user.role.nombre','vecino');
        $this->assertNotNull($response->json('expires_at'));
        $this->postJson('/api/auth/register',$this->registration($invite['codigo'],['email'=>'segunda@example.test']))->assertUnprocessable();
        $this->assertDatabaseMissing('usuarios',['email'=>'segunda@example.test']);
        $this->assertNotNull(Invitacion::find($invite['invitacion']['id_invitacion'])->usada_en);
        $this->assertStringNotContainsString($invite['codigo'],json_encode(BitacoraAuditoria::all()));
    }

    public function test_email_bound_invitation_rejects_another_address(): void
    {
        $invite = $this->invitation(['email'=>'destino@example.test']);
        $this->postJson('/api/auth/register',$this->registration($invite['codigo']))->assertUnprocessable();
        $this->postJson('/api/auth/register',$this->registration($invite['codigo'],['email'=>'destino@example.test']))->assertCreated();
        $delivery = EnvioCorreo::where('invitacion_id',$invite['invitacion']['id_invitacion'])->firstOrFail();
        $raw = DB::table('envios_correo')->where('id',$delivery->id)->value('contenido');
        $this->assertStringNotContainsString($invite['codigo'],$raw);
        $this->assertStringContainsString('/registro#codigo=',$delivery->contenido['url']);
    }

    public function test_code_only_invitation_keeps_membership_and_email_binding_without_sending_mail(): void
    {
        $before = EnvioCorreo::count();
        $invite = $this->invitation(['email'=>'destino@example.test','entrega'=>'codigo','dias'=>5]);
        $this->assertSame('codigo', $invite['entrega']);
        $this->assertSame('sin_envio', $invite['correo']);
        $this->assertSame($before, EnvioCorreo::count());
        Queue::assertNothingPushed();
        $this->postJson('/api/invitaciones/validar',['codigo'=>$invite['codigo']])->assertOk()
            ->assertJsonPath('departamento','3B')->assertJsonPath('email','destino@example.test');
        $this->postJson('/api/auth/register',$this->registration($invite['codigo']))->assertUnprocessable();
        $this->postJson('/api/auth/register',$this->registration($invite['codigo'],['email'=>'destino@example.test']))
            ->assertCreated()->assertJsonPath('user.comunidad_id',$this->admin->comunidad_id)
            ->assertJsonPath('user.departamento','3B');
        $this->assertStringNotContainsString($invite['codigo'],json_encode(BitacoraAuditoria::all()));
    }

    public function test_link_delivery_does_not_send_mail_and_email_delivery_requires_a_recipient(): void
    {
        $before = EnvioCorreo::count();
        $invite = $this->invitation(['entrega'=>'enlace']);
        $this->assertSame('enlace', $invite['entrega']);
        $this->assertStringContainsString('/registro#codigo='.$invite['codigo'],$invite['url']);
        $this->assertSame($before, EnvioCorreo::count());
        Queue::assertNothingPushed();
        $this->postJson('/api/invitaciones',['entrega'=>'correo'])->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->postJson('/api/invitaciones',['entrega'=>'invalid'])->assertUnprocessable()->assertJsonValidationErrors('entrega');
        $sent = $this->invitation(['entrega'=>'correo','email'=>'destino@example.test']);
        $this->assertSame('encolado',$sent['correo']);
        $this->assertSame($before+1, EnvioCorreo::count());
        Queue::assertPushed(SendEmail::class,1);
    }

    public function test_expired_revoked_or_inactive_community_invitation_cannot_register(): void
    {
        foreach (['expired','revoked','inactive'] as $case) {
            $invite = $this->invitation();
            $model = Invitacion::findOrFail($invite['invitacion']['id_invitacion']);
            if ($case === 'expired') $model->update(['vence_en'=>now()->subMinute()]);
            if ($case === 'revoked') $this->patchJson('/api/invitaciones/'.$model->id_invitacion.'/revocar')->assertNoContent();
            if ($case === 'inactive') $model->comunidad->update(['activa'=>false]);
            $this->postJson('/api/auth/register',$this->registration($invite['codigo']))->assertUnprocessable();
        }
    }

    public function test_neighbors_cannot_invite_or_create_users(): void
    {
        Sanctum::actingAs($this->neighbor);
        $this->postJson('/api/invitaciones',[])->assertForbidden();
        $this->getJson('/api/usuarios')->assertForbidden();
        $this->postJson('/api/usuarios',[])->assertForbidden();
    }

    public function test_admin_can_create_a_neighbor_but_not_promote_or_move_them(): void
    {
        Sanctum::actingAs($this->admin);
        $payload = ['nombre'=>'Alta directa','email'=>'alta@example.test','departamento'=>'7A',
            'password'=>'Vecino2026!','password_confirmation'=>'Vecino2026!'];
        $response = $this->postJson('/api/usuarios',$payload)->assertCreated()->assertJsonPath('role.nombre','vecino')
            ->assertJsonPath('comunidad_id',$this->admin->comunidad_id)->assertJsonPath('departamento','7A');
        $id = $response->json('id_usuario');
        $this->patchJson('/api/usuarios/'.$id,['rol'=>'administrador'])->assertForbidden();
        $this->patchJson('/api/usuarios/'.$id,['comunidad_id'=>$this->other->id_comunidad])->assertForbidden();
        $this->postJson('/api/invitaciones',['comunidad_id'=>$this->other->id_comunidad])->assertForbidden();
    }

    public function test_disabling_a_user_revokes_existing_tokens(): void
    {
        $token = $this->neighbor->createToken('test')->accessToken;
        Sanctum::actingAs($this->admin);
        $this->patchJson('/api/usuarios/'.$this->neighbor->id_usuario,['activo'=>false])->assertOk();
        $this->assertDatabaseMissing('personal_access_tokens',['id'=>$token->id]);
        Sanctum::actingAs($this->neighbor->fresh());
        $this->getJson('/api/incidencias')->assertUnauthorized();
    }

    public function test_superadmin_can_invite_and_create_an_admin_in_another_building(): void
    {
        Sanctum::actingAs($this->super);
        $this->postJson('/api/invitaciones',['comunidad_id'=>$this->other->id_comunidad,'departamento'=>'1A'])->assertCreated();
        $this->postJson('/api/usuarios',['nombre'=>'Administradora B','email'=>'adminb@example.test','rol'=>'administrador',
            'comunidad_id'=>$this->other->id_comunidad,'password'=>'Admin2026!','password_confirmation'=>'Admin2026!'])->assertCreated()->assertJsonPath('role.nombre','administrador');
    }

    public function test_workflow_rejects_skips_stale_edits_and_provider_closure(): void
    {
        $incident = Incidencia::where('estado_actual','asignado')->firstOrFail();
        Sanctum::actingAs($this->admin);
        $endpoint = '/api/incidencias/'.$incident->id_incidencia.'/estado';
        $this->patchJson($endpoint,['estado'=>'cerrado','estado_anterior'=>'asignado','comentario'=>'Salto'])->assertUnprocessable();
        $this->patchJson($endpoint,['estado'=>'en_proceso','estado_anterior'=>'asignado'])->assertOk();
        $this->patchJson($endpoint,['estado'=>'resuelto','estado_anterior'=>'asignado','comentario'=>'Viejo'])->assertConflict();
        $this->patchJson($endpoint,['estado'=>'resuelto','estado_anterior'=>'en_proceso','comentario'=>'Trabajo terminado'])->assertOk();
        $assignedProvider = User::create(['nombre'=>'Proveedor asignado de prueba','email'=>'proveedor.qa@example.test',
            'password_hash'=>'Proveedor2026!','rol_id'=>Role::where('nombre','proveedor')->firstOrFail()->id_rol,
            'proveedor_id'=>$incident->proveedor_id,'comunidad_id'=>$incident->comunidad_id]);
        Sanctum::actingAs($assignedProvider);
        $this->patchJson($endpoint,['estado'=>'cerrado','estado_anterior'=>'resuelto','comentario'=>'No permitido'])->assertForbidden();
        Sanctum::actingAs($this->admin);
        $this->patchJson($endpoint,['estado'=>'cerrado','estado_anterior'=>'resuelto','comentario'=>'Trabajo validado'])->assertOk();
        $this->assertNotNull($incident->fresh()->fecha_resolucion);
    }

    public function test_failed_audit_rolls_back_incident_history_and_notifications(): void
    {
        Sanctum::actingAs($this->admin);
        $incident = Incidencia::where('estado_actual','asignado')->firstOrFail();
        $before = [HistorialEstado::count(),EnvioCorreo::count()];
        $this->mock(AuditService::class,function (MockInterface $mock) {
            $mock->shouldReceive('record')->andThrow(new \RuntimeException('Simulación de fallo de auditoría'));
        });
        $this->patchJson('/api/incidencias/'.$incident->id_incidencia.'/estado',[
            'estado'=>'en_proceso','estado_anterior'=>'asignado',
        ])->assertServerError();
        $this->assertSame('asignado',$incident->fresh()->estado_actual);
        $this->assertSame($before,[HistorialEstado::count(),EnvioCorreo::count()]);
    }

    public function test_provider_dashboard_contains_only_assignments_and_unlinked_provider_gets_no_access(): void
    {
        $provider = User::where('email','proveedor@gestionincidencias.test')->firstOrFail();
        Sanctum::actingAs($provider);
        $expected = Incidencia::where('proveedor_id',$provider->proveedor_id)->count();
        $this->getJson('/api/dashboard')->assertOk()->assertJsonPath('total',$expected);
        $provider->update(['proveedor_id'=>null]);
        Sanctum::actingAs($provider->fresh());
        $this->getJson('/api/incidencias')->assertForbidden();
    }

    public function test_payment_scope_and_repeated_demo_confirmation_are_safe(): void
    {
        $foreign = $this->foreignIncident();
        Sanctum::actingAs($this->neighbor);
        $this->postJson('/api/pagos',['incidencia_id'=>$foreign->id_incidencia,'monto'=>100])->assertForbidden();
        $payment = Pago::where('usuario_id',$this->neighbor->id_usuario)->where('estado_pago','pendiente')->firstOrFail();
        $this->postJson('/api/pagos/'.$payment->id_pago.'/confirmar-demo')->assertForbidden();
        Sanctum::actingAs($this->admin);
        $this->postJson('/api/pagos/'.$payment->id_pago.'/confirmar-demo')->assertOk();
        $paidAt = $payment->fresh()->fecha_pago;
        $this->travel(1)->hours();
        $this->postJson('/api/pagos/'.$payment->id_pago.'/confirmar-demo')->assertOk();
        $this->assertTrue($paidAt->eq($payment->fresh()->fecha_pago));
    }

    public function test_search_finds_a_report_outside_the_first_page(): void
    {
        $target = Incidencia::firstOrFail();
        $target->update(['titulo'=>'Reporte único de búsqueda','fecha_creacion'=>now()->subMonths(2)]);
        for ($i=0;$i<22;$i++) Incidencia::create(['titulo'=>'Adicional '.$i,'descripcion'=>'Prueba','prioridad'=>'media',
            'vecino_id'=>$this->neighbor->id_usuario,'comunidad_id'=>$this->neighbor->comunidad_id]);
        Sanctum::actingAs($this->neighbor);
        $this->getJson('/api/incidencias?buscar='.urlencode('único de búsqueda'))->assertOk()->assertJsonPath('total',1);
    }

    public function test_attachment_is_private_and_uploaded_metadata_is_consistent(): void
    {
        Storage::fake('local');
        config(['filesystems.default'=>'local']);
        Sanctum::actingAs($this->neighbor);
        $response = $this->post('/api/incidencias',['titulo'=>'Con evidencia','descripcion'=>'Archivo','prioridad'=>'media',
            'archivos'=>[UploadedFile::fake()->create('evidencia.pdf',10,'application/pdf')]],['Accept'=>'application/json'])->assertCreated();
        $file = $response->json('archivos.0');
        Storage::disk('local')->assertExists($file['ruta']);
        $this->get('/api/archivos/'.$file['id_archivo'].'/descargar')->assertOk();
        $foreign = $this->foreignIncident();
        Sanctum::actingAs(User::find($foreign->vecino_id));
        $this->getJson('/api/archivos/'.$file['id_archivo'].'/descargar')->assertForbidden();
    }

    public function test_sql_rejects_invalid_subscription_dates_and_negative_payments(): void
    {
        $caught = 0;
        foreach ([
            fn () => DB::table('pagos')->where('id_pago',Pago::first()->id_pago)->update(['monto'=>-1]),
            fn () => DB::table('incidencias')->where('id_incidencia',Incidencia::first()->id_incidencia)->update(['estado_actual'=>'invalido']),
            fn () => DB::table('suscripciones')->update(['fecha_inicio'=>'2026-10-10','fecha_fin'=>'2026-01-01']),
        ] as $write) {
            try { $write(); } catch (QueryException $error) { $caught++; }
        }
        $this->assertSame(3,$caught);
    }

    public function test_sendgrid_job_uses_the_private_key_and_does_not_resend_completed_mail(): void
    {
        config(['services.sendgrid.enabled'=>true,'services.sendgrid.api_key'=>'test-key','mail.from.address'=>'avisos@example.com']);
        Http::fake(['https://api.sendgrid.com/v3/mail/send'=>Http::response('',202,['X-Message-Id'=>'test-message'])]);
        $delivery = EnvioCorreo::create(['destinatario'=>'destino@example.com','asunto'=>'Prueba',
            'contenido'=>['titulo'=>'Hola','mensaje'=>'Correo de prueba','url'=>'https://example.com/incidencias/1']]);
        (new SendEmail($delivery->id))->handle();
        (new SendEmail($delivery->id))->handle();
        Http::assertSentCount(1);
        Http::assertSent(fn ($r) => $r->hasHeader('Authorization','Bearer test-key') && $r['personalizations'][0]['to'][0]['email']==='destino@example.com');
        $this->assertSame('enviado',$delivery->fresh()->estado);
        $this->assertSame('test-message',$delivery->fresh()->referencia);
    }

    public function test_expired_tokens_stop_authenticating(): void
    {
        $login = $this->postJson('/api/auth/login',['email'=>$this->admin->email,'password'=>'Demo2026!'])->assertOk();
        $this->travel(13)->hours();
        $this->withToken($login->json('token'))->getJson('/api/auth/me')->assertUnauthorized();
    }

    public function test_registration_and_invitation_consumption_roll_back_together(): void
    {
        $invite = $this->invitation();
        $this->mock(AuditService::class,function (MockInterface $mock) {
            $mock->shouldReceive('record')->andThrow(new \RuntimeException('Fallo de auditoría durante el registro'));
        });
        $this->postJson('/api/auth/register',$this->registration($invite['codigo']))->assertServerError();
        $this->assertDatabaseMissing('usuarios',['email'=>'nueva@example.test']);
        $this->assertNull(Invitacion::find($invite['invitacion']['id_invitacion'])->usada_en);
    }

    public function test_uploaded_objects_are_removed_when_incident_transaction_fails(): void
    {
        Storage::fake('local');
        config(['filesystems.default'=>'local']);
        Sanctum::actingAs($this->neighbor);
        $this->mock(AuditService::class,function (MockInterface $mock) {
            $mock->shouldReceive('record')->andThrow(new \RuntimeException('Fallo de auditoría con evidencia'));
        });
        $this->post('/api/incidencias',['titulo'=>'Revertir evidencia','descripcion'=>'Archivo','prioridad'=>'media',
            'archivos'=>[UploadedFile::fake()->create('evidencia.pdf',10,'application/pdf')]],['Accept'=>'application/json'])->assertServerError();
        $this->assertDatabaseMissing('incidencias',['titulo'=>'Revertir evidencia']);
        $this->assertSame([],Storage::disk('local')->allFiles());
    }

    public function test_sendgrid_rejection_does_not_mark_a_message_sent(): void
    {
        config(['services.sendgrid.enabled'=>true,'services.sendgrid.api_key'=>'test-key']);
        Http::fake(['https://api.sendgrid.com/v3/mail/send'=>Http::response('',503)]);
        $delivery = EnvioCorreo::create(['destinatario'=>'destino@example.com','asunto'=>'Prueba',
            'contenido'=>['titulo'=>'Hola','mensaje'=>'Correo de prueba']]);
        try { (new SendEmail($delivery->id))->handle(); $this->fail('El rechazo debe producir reintento.'); }
        catch (\RuntimeException $error) { $this->assertStringContainsString('503',$error->getMessage()); }
        $this->assertNull($delivery->fresh()->enviado_en);
        $this->assertSame('pendiente',$delivery->fresh()->estado);
    }

    public function test_notification_inbox_and_read_actions_are_personal(): void
    {
        $own = Notificacion::create(['tipo'=>'sistema','asunto'=>'Propio','mensaje'=>'Para el vecino','usuario_id'=>$this->neighbor->id_usuario]);
        $foreign = Notificacion::create(['tipo'=>'sistema','asunto'=>'Ajeno','mensaje'=>'Para admin','usuario_id'=>$this->admin->id_usuario]);
        Sanctum::actingAs($this->neighbor);
        $this->getJson('/api/notificaciones')->assertOk()->assertJsonPath('no_leidas',1)->assertJsonCount(1,'avisos.data');
        $this->patchJson('/api/notificaciones/'.$foreign->id_notificacion.'/leer')->assertForbidden();
        $this->patchJson('/api/notificaciones/'.$own->id_notificacion.'/leer')->assertOk()->assertJsonPath('leida',true);
        $this->assertFalse($foreign->fresh()->leida);
    }

    public function test_demo_checkout_details_are_scoped_to_authorized_payments(): void
    {
        $payment = Pago::where('usuario_id',$this->neighbor->id_usuario)->firstOrFail();
        Sanctum::actingAs($this->neighbor);
        $this->getJson('/api/pagos/demo/'.$payment->id_deuda_adams)->assertNotFound();
        Sanctum::actingAs($this->admin);
        $this->getJson('/api/pagos/demo/'.$payment->id_deuda_adams)->assertOk()->assertJsonPath('id_pago',$payment->id_pago);
        $foreignIncident = $this->foreignIncident();
        Sanctum::actingAs(User::find($foreignIncident->vecino_id));
        $this->getJson('/api/pagos/demo/'.$payment->id_deuda_adams)->assertNotFound();
    }

    public function test_demo_checkout_is_not_exposed_in_real_payment_mode(): void
    {
        config(['services.adamspay.mock'=>false]);
        Sanctum::actingAs($this->admin);
        $payment = Pago::firstOrFail();
        $this->getJson('/api/pagos/demo/'.$payment->id_deuda_adams)->assertNotFound();
    }
}
