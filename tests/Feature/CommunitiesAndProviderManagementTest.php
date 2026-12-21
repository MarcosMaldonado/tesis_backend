<?php

namespace Tests\Feature;

use App\Models\{Comunidad, Incidencia, Proveedor, User};
use App\Services\AuditService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Mockery\MockInterface;
use Tests\TestCase;

class CommunitiesAndProviderManagementTest extends TestCase
{
    use RefreshDatabase;
    private User $super;
    private User $admin;
    protected function setUp(): void
    {
        parent::setUp();$this->seed();Queue::fake();
        $this->super=User::where('email','super@gestionincidencias.test')->firstOrFail();
        $this->admin=User::where('email','admin@gestionincidencias.test')->firstOrFail();
    }

    public function test_super_can_create_edit_deactivate_reactivate_and_search_buildings(): void
    {
        Sanctum::actingAs($this->super);
        $id=$this->postJson('/api/comunidades',['nombre'=>'Edificio nuevo','direccion'=>'Calle 123','ciudad'=>'Asunción'])->assertCreated()->json('id_comunidad');
        $this->patchJson('/api/comunidades/'.$id,['nombre'=>'Edificio actualizado'])->assertOk();
        $this->deleteJson('/api/comunidades/'.$id)->assertNoContent();
        $this->getJson('/api/comunidades?buscar=actualizado&estado=inactivos&per_page=1')->assertOk()->assertJsonCount(1,'data')->assertJsonPath('data.0.activa',false);
        $this->getJson('/api/comunidades/'.$id)->assertOk()->assertJsonCount(0,'administradores');
        $this->patchJson('/api/comunidades/'.$id,['activa'=>true])->assertOk()->assertJsonPath('activa',true);
        $this->assertDatabaseHas('bitacora_auditorias',['entidad'=>'comunidad','entidad_id'=>$id,'accion'=>'crear']);
    }

    public function test_admin_only_reads_and_edits_own_building_and_cannot_change_status(): void
    {
        $other=Comunidad::create(['nombre'=>'Ajena','direccion'=>'Calle','ciudad'=>'Asunción']);
        Sanctum::actingAs($this->admin);
        $this->getJson('/api/comunidades')->assertOk()->assertJsonCount(1,'data');
        $this->getJson('/api/comunidades/'.$this->admin->comunidad_id)->assertOk()->assertJsonPath('administradores.0.id_usuario',$this->admin->id_usuario);
        $this->patchJson('/api/comunidades/'.$this->admin->comunidad_id,['telefono'=>'0981123456'])->assertOk();
        $this->patchJson('/api/comunidades/'.$this->admin->comunidad_id,['activa'=>false])->assertForbidden();
        $this->getJson('/api/comunidades/'.$other->id_comunidad)->assertForbidden();
        $this->patchJson('/api/comunidades/'.$other->id_comunidad,['nombre'=>'No'])->assertForbidden();
        $this->postJson('/api/comunidades',['nombre'=>'No'])->assertForbidden();
    }

    public function test_building_deactivation_revokes_tokens_without_deleting_users_or_incidents(): void
    {
        $this->admin->createToken('session');
        $users=User::count();$incidents=Incidencia::count();
        Sanctum::actingAs($this->super);
        $this->patchJson('/api/comunidades/'.$this->admin->comunidad_id,['activa'=>false])->assertOk();
        $this->assertSame(0,$this->admin->tokens()->count());
        $this->assertSame($users,User::count());$this->assertSame($incidents,Incidencia::count());
        Sanctum::actingAs($this->admin->fresh());
        $this->getJson('/api/incidencias')->assertForbidden();
    }

    public function test_provider_can_be_created_searched_deactivated_and_restored_with_history(): void
    {
        Sanctum::actingAs($this->admin);
        $id=$this->postJson('/api/proveedores',['nombre_completo'=>'Servicio de prueba','nif_ruc'=>'QA-123','especialidad'=>'Pintura'])->assertCreated()->json('id_proveedor');
        $this->getJson('/api/proveedores?buscar=QA-123&per_page=1')->assertOk()->assertJsonCount(1,'data');
        $this->patchJson('/api/proveedores/'.$id,['telefono'=>'123456'])->assertOk();
        $incident=Incidencia::firstOrFail();$incident->update(['proveedor_id'=>$id,'estado_actual'=>'resuelto']);
        $this->deleteJson('/api/proveedores/'.$id)->assertNoContent();
        $this->assertSoftDeleted('proveedores',['id_proveedor'=>$id]);
        $this->getJson('/api/proveedores?buscar=QA-123')->assertOk()->assertJsonCount(0,'data');
        $this->getJson('/api/proveedores?buscar=QA-123&estado=inactivos')->assertOk()->assertJsonCount(1,'data');
        $this->getJson('/api/proveedores/'.$id)->assertOk()->assertJsonPath('nombre_completo','Servicio de prueba');
        $this->getJson('/api/incidencias/'.$incident->id_incidencia)->assertOk()->assertJsonPath('proveedor.nombre_completo','Servicio de prueba');
        $this->patchJson('/api/proveedores/'.$id.'/restaurar')->assertOk()->assertJsonPath('deleted_at',null);
        $this->assertFalse(Proveedor::findOrFail($id)->trashed());
        $this->postJson('/api/proveedores',['nombre_completo'=>'Duplicado','nif_ruc'=>'QA-123','especialidad'=>'Pintura'])->assertUnprocessable();
    }

    public function test_provider_with_open_work_cannot_be_deactivated_and_inactive_provider_cannot_be_assigned(): void
    {
        Sanctum::actingAs($this->admin);
        $incident=Incidencia::whereNotNull('proveedor_id')->firstOrFail();
        $incident->update(['estado_actual'=>'en_proceso']);
        $this->deleteJson('/api/proveedores/'.$incident->proveedor_id)->assertUnprocessable();
        $provider=Proveedor::create(['nombre_completo'=>'Inactivo','nif_ruc'=>'QA-INACTIVO','especialidad'=>'Prueba']);$provider->delete();
        $pending=Incidencia::where('estado_actual','pendiente')->firstOrFail();
        $this->patchJson('/api/incidencias/'.$pending->id_incidencia.'/asignar',['proveedor_id'=>$provider->id_proveedor])->assertUnprocessable();
    }

    public function test_provider_deactivation_revokes_linked_sessions_and_failed_audit_rolls_back(): void
    {
        $user=User::where('email','proveedor@gestionincidencias.test')->firstOrFail();
        Incidencia::where('proveedor_id',$user->proveedor_id)->update(['estado_actual'=>'resuelto']);
        $user->createToken('session');
        Sanctum::actingAs($this->admin);
        $this->mock(AuditService::class,fn (MockInterface $mock)=>$mock->shouldReceive('record')->andThrow(new \RuntimeException('Audit unavailable')));
        $this->deleteJson('/api/proveedores/'.$user->proveedor_id)->assertServerError();
        $this->assertNotNull(Proveedor::find($user->proveedor_id));
        $this->assertSame(1,$user->tokens()->count());
    }

    public function test_residents_cannot_access_management_and_query_parameters_are_validated(): void
    {
        Sanctum::actingAs(User::where('email','vecino@gestionincidencias.test')->firstOrFail());
        $this->getJson('/api/proveedores')->assertForbidden();$this->getJson('/api/comunidades')->assertForbidden();
        Sanctum::actingAs($this->admin);
        $this->getJson('/api/proveedores?estado=invalid')->assertUnprocessable();
        $this->getJson('/api/comunidades?per_page=1000')->assertUnprocessable();
    }
}
