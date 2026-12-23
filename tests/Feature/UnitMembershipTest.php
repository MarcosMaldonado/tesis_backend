<?php

namespace Tests\Feature;

use App\Models\{Comunidad,Invitacion,UnidadComunidad,User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class UnitMembershipTest extends TestCase
{
    use RefreshDatabase;
    private User $admin;
    private User $neighbor;
    private UnidadComunidad $unit;
    private UnidadComunidad $inactive;
    private UnidadComunidad $foreign;

    protected function setUp(): void
    {
        parent::setUp();$this->seed();Queue::fake();
        $this->admin=User::where('email','admin@gestionincidencias.test')->firstOrFail();
        $this->neighbor=User::where('email','vecino@gestionincidencias.test')->firstOrFail();
        $this->unit=UnidadComunidad::create(['comunidad_id'=>$this->admin->comunidad_id,'codigo'=>'3B','activa'=>true]);
        $this->inactive=UnidadComunidad::create(['comunidad_id'=>$this->admin->comunidad_id,'codigo'=>'4B','activa'=>false]);
        $other=Comunidad::create(['nombre'=>'Otro edificio','direccion'=>'Otra','ciudad'=>'Asunción']);
        $this->foreign=UnidadComunidad::create(['comunidad_id'=>$other->id_comunidad,'codigo'=>'1A','activa'=>true]);
        Sanctum::actingAs($this->admin);
    }

    private function account(string $email): array
    {
        return ['nombre'=>'Vecino unidad','email'=>$email,'password'=>'Vecino2026!','password_confirmation'=>'Vecino2026!'];
    }
    private function registration(string $code,string $email='unit-register@example.test'): array
    {
        return [...$this->account($email),'codigo'=>$code];
    }
    private function userUrl(): string {return '/api/usuarios/'.$this->neighbor->id_usuario;}

    public function test_existing_neighbor_can_be_linked_without_losing_legacy_text_implicitly(): void
    {
        $this->neighbor->update(['departamento'=>'Anterior 2A']);
        $this->patchJson($this->userUrl(),['telefono'=>'123'])->assertOk()->assertJsonPath('departamento','Anterior 2A')->assertJsonPath('unidad_id',null);
        $this->patchJson($this->userUrl(),['unidad_id'=>$this->unit->id,'departamento'=>'Etiqueta falsa'])
            ->assertOk()->assertJsonPath('unidad_id',$this->unit->id)->assertJsonPath('departamento','3B');
        $this->patchJson($this->userUrl(),['telefono'=>'456'])->assertOk()->assertJsonPath('unidad_id',$this->unit->id);
        $this->patchJson($this->userUrl(),['unidad_id'=>null])->assertOk()->assertJsonPath('unidad_id',null)->assertJsonPath('departamento',null);
    }

    public function test_direct_accounts_share_a_registered_unit_without_creating_extra_catalog_units(): void
    {
        foreach (['unit-direct-1@example.test','unit-direct-2@example.test'] as $email) {
            $this->postJson('/api/usuarios',[...$this->account($email),'unidad_id'=>$this->unit->id])
                ->assertCreated()->assertJsonPath('unidad_id',$this->unit->id)->assertJsonPath('departamento','3B')
                ->assertJsonPath('comunidad_id',$this->admin->comunidad_id)->assertJsonPath('role.nombre','vecino');
        }
        $this->assertSame(3,UnidadComunidad::count());
    }

    public function test_custom_invitation_binds_the_unit_and_public_registration_cannot_replace_it(): void
    {
        $invite=$this->postJson('/api/invitaciones',['unidad_id'=>$this->unit->id,'departamento'=>'Falso',
            'codigo_personalizado'=>'Arasy-3B-Unit-2026','dias'=>3,'entrega'=>'codigo'])->assertCreated()
            ->assertJsonPath('invitacion.unidad_id',$this->unit->id)->assertJsonPath('invitacion.departamento','3B')->json();
        $code=$invite['codigo'];
        $this->postJson('/api/invitaciones/validar',['codigo'=>$code])->assertOk()->assertJsonPath('unidad_id',$this->unit->id);
        $this->postJson('/api/auth/register',[...$this->registration($code),'unidad_id'=>$this->foreign->id])
            ->assertUnprocessable()->assertJsonValidationErrors('unidad_id');
        $this->assertNull(Invitacion::findOrFail($invite['invitacion']['id_invitacion'])->usada_en);
        $this->postJson('/api/auth/register',$this->registration($code))->assertCreated()
            ->assertJsonPath('user.unidad_id',$this->unit->id)->assertJsonPath('user.departamento','3B');
        $this->postJson('/api/auth/register',$this->registration($code,'unit-register-2@example.test'))->assertUnprocessable();
    }

    public function test_inactive_foreign_or_missing_units_cannot_be_assigned(): void
    {
        foreach ([$this->inactive->id,$this->foreign->id,999999,0] as $unitId) {
            $this->patchJson($this->userUrl(),['unidad_id'=>$unitId])->assertUnprocessable()->assertJsonValidationErrors('unidad_id');
            $this->postJson('/api/usuarios',[...$this->account('invalid-unit@example.test'),'unidad_id'=>$unitId])
                ->assertUnprocessable()->assertJsonValidationErrors('unidad_id');
            $this->postJson('/api/invitaciones',['unidad_id'=>$unitId])->assertUnprocessable()->assertJsonValidationErrors('unidad_id');
        }
        $this->assertSame(0,Invitacion::count());
        $this->assertNull($this->neighbor->fresh()->unidad_id);
        $this->getJson('/api/comunidades/'.$this->foreign->comunidad_id.'/unidades')->assertForbidden();
    }

    public function test_inactive_existing_link_is_retained_but_pending_invitation_cannot_register(): void
    {
        $this->patchJson($this->userUrl(),['unidad_id'=>$this->unit->id])->assertOk();
        $invite=$this->postJson('/api/invitaciones',['unidad_id'=>$this->unit->id,'entrega'=>'codigo'])->assertCreated()->json();
        $this->patchJson('/api/comunidades/'.$this->admin->comunidad_id.'/unidades/'.$this->unit->id,['activa'=>false])->assertOk();
        $this->patchJson($this->userUrl(),['unidad_id'=>$this->unit->id,'telefono'=>'123'])->assertOk()->assertJsonPath('unidad_id',$this->unit->id);
        $this->postJson('/api/invitaciones/validar',['codigo'=>$invite['codigo']])->assertUnprocessable();
        $this->postJson('/api/auth/register',$this->registration($invite['codigo']))->assertUnprocessable();
    }

    public function test_superadmin_building_change_drops_old_unit_and_accepts_only_target_building_units(): void
    {
        $this->patchJson($this->userUrl(),['unidad_id'=>$this->unit->id])->assertOk();
        Sanctum::actingAs(User::where('email','super@gestionincidencias.test')->firstOrFail());
        $this->patchJson($this->userUrl(),['comunidad_id'=>$this->foreign->comunidad_id])
            ->assertOk()->assertJsonPath('unidad_id',null)->assertJsonPath('departamento',null);
        $this->patchJson($this->userUrl(),['unidad_id'=>$this->unit->id])->assertUnprocessable();
        $this->patchJson($this->userUrl(),['unidad_id'=>$this->foreign->id])->assertOk()->assertJsonPath('departamento','1A');
    }

    public function test_unit_field_is_restricted_to_authorized_user_management(): void
    {
        foreach (['vecino','proveedor'] as $account) {
            Sanctum::actingAs(User::where('email',$account.'@gestionincidencias.test')->firstOrFail());
            $this->patchJson($this->userUrl(),['unidad_id'=>$this->unit->id])->assertForbidden();
            $this->postJson('/api/invitaciones',['unidad_id'=>$this->unit->id])->assertForbidden();
        }
        $this->assertNull($this->neighbor->fresh()->unidad_id);
    }
}
