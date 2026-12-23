<?php

namespace Tests\Feature;

use App\Models\{Comunidad, Incidencia, Pago, User};
use App\Services\IncidentNotifications;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB, Password, Queue};
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class UserDeletionTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $neighbor;
    private User $super;

    protected function setUp(): void
    {
        parent::setUp();$this->seed();Queue::fake();
        $this->admin=User::where('email','admin@gestionincidencias.test')->firstOrFail();
        $this->neighbor=User::where('email','vecino@gestionincidencias.test')->firstOrFail();
        $this->super=User::where('email','super@gestionincidencias.test')->firstOrFail();
    }

    private function url(User $user): string { return '/api/usuarios/'.$user->id_usuario; }

    public function test_delete_revokes_access_preserves_history_and_supports_inactive_restore(): void
    {
        $incident=Incidencia::where('vecino_id',$this->neighbor->id_usuario)->firstOrFail();
        $payment=Pago::create(['id_deuda_adams'=>'manual-deletion-test','doc_id'=>'manual-deletion-test','monto'=>1000,'moneda'=>'PYG','estado_pago'=>'pendiente','comunidad_id'=>$this->neighbor->comunidad_id,
            'usuario_id'=>$this->neighbor->id_usuario,'tipo'=>'alquiler','origen'=>'manual','concepto'=>'Pago histórico','pago_por_vecino'=>true]);
        $token=$this->neighbor->createToken('old-session');
        Password::broker()->createToken($this->neighbor);
        $before=[Incidencia::count(),Pago::count()];
        Sanctum::actingAs($this->admin);
        $this->deleteJson($this->url($this->neighbor))->assertOk();
        $this->assertSoftDeleted('usuarios',['id_usuario'=>$this->neighbor->id_usuario,'activo'=>false]);
        $this->assertNull(User::find($this->neighbor->id_usuario));
        $this->assertDatabaseMissing('personal_access_tokens',['id'=>$token->accessToken->id]);
        $this->assertDatabaseMissing('password_reset_tokens',['email'=>$this->neighbor->email]);
        $this->assertSame($before,[Incidencia::count(),Pago::count()]);
        $this->assertSame($this->neighbor->nombre,$incident->fresh()->vecino->nombre);
        $this->assertSame($this->neighbor->nombre,$payment->fresh()->usuario->nombre);
        $this->assertDatabaseHas('bitacora_auditorias',['entidad'=>'usuario','entidad_id'=>$this->neighbor->id_usuario,'accion'=>'eliminar']);
        $this->getJson('/api/usuarios')->assertOk()->assertDontSee($this->neighbor->email);
        $this->getJson('/api/usuarios?eliminados=1')->assertOk()->assertSee($this->neighbor->email);
        $this->patchJson($this->url($this->neighbor),['activo'=>true])->assertNotFound();
        $this->patchJson($this->url($this->neighbor).'/restaurar')->assertOk();
        $restored=User::findOrFail($this->neighbor->id_usuario);
        $this->assertFalse($restored->activo);
        $this->assertDatabaseHas('bitacora_auditorias',['entidad_id'=>$restored->id_usuario,'accion'=>'restaurar']);
        $this->getJson('/api/usuarios?eliminados=1')->assertOk()->assertDontSee($restored->email);
        $this->patchJson($this->url($restored),['activo'=>true])->assertOk()->assertJsonPath('activo',true);
    }

    public function test_manager_cannot_delete_or_restore_own_super_other_building_or_non_neighbor_accounts(): void
    {
        $other=Comunidad::create(['nombre'=>'Ajena','direccion'=>'Otra','ciudad'=>'Asunción']);
        $foreign=User::create(['nombre'=>'Ajeno','email'=>'foreign@example.test','password_hash'=>'Test2026!',
            'comunidad_id'=>$other->id_comunidad,'rol_id'=>$this->neighbor->rol_id]);
        $provider=User::where('email','proveedor@gestionincidencias.test')->firstOrFail();
        Sanctum::actingAs($this->admin);
        foreach ([$this->admin,$this->super,$foreign,$provider] as $target) $this->deleteJson($this->url($target))->assertForbidden();
        foreach ([$foreign,$provider] as $target) {
            $target->update(['activo'=>false]);$target->delete();
            $this->patchJson($this->url($target).'/restaurar')->assertForbidden();
        }
        Sanctum::actingAs($this->neighbor);
        $this->deleteJson($this->url($this->admin))->assertForbidden();
        $this->patchJson($this->url($foreign).'/restaurar')->assertForbidden();
        $this->getJson('/api/usuarios?eliminados=1')->assertForbidden();
        Sanctum::actingAs($this->super);
        $this->deleteJson($this->url($this->super))->assertForbidden();
    }

    public function test_super_cannot_remove_last_active_building_admin_but_can_after_a_replacement_exists(): void
    {
        Sanctum::actingAs($this->super);
        $this->deleteJson($this->url($this->admin))->assertUnprocessable();
        User::create(['nombre'=>'Reemplazo','email'=>'replacement@example.test','password_hash'=>'Test2026!',
            'comunidad_id'=>$this->admin->comunidad_id,'rol_id'=>$this->admin->rol_id]);
        $this->deleteJson($this->url($this->admin))->assertOk();
        $this->assertSoftDeleted($this->admin);
    }

    public function test_archived_email_stays_reserved_no_credentials_can_reactivate_it_and_no_notifications_are_queued(): void
    {
        Sanctum::actingAs($this->admin);
        $this->deleteJson($this->url($this->neighbor))->assertOk();
        $this->postJson('/api/usuarios',['nombre'=>'Duplicado','email'=>$this->neighbor->email,'password'=>'Test2026!',
            'password_confirmation'=>'Test2026!'])->assertUnprocessable();
        $incident=Incidencia::where('vecino_id',$this->neighbor->id_usuario)->firstOrFail();
        $before=DB::table('envios_correo')->count();
        app(IncidentNotifications::class)->notify($incident,'actualizada');
        $this->assertSame($before,DB::table('envios_correo')->count());
        $this->app['auth']->forgetGuards();
        $this->postJson('/api/auth/login',['email'=>$this->neighbor->email,'password'=>'Demo2026!'])->assertUnprocessable();
        $this->getJson('/api/auth/me')->assertUnauthorized();
        $this->postJson('/api/auth/forgot-password',['email'=>$this->neighbor->email])->assertOk();
        $this->assertDatabaseMissing('password_reset_tokens',['email'=>$this->neighbor->email]);
        $this->assertTrue(User::withTrashed()->findOrFail($this->neighbor->id_usuario)->trashed());
    }
}
