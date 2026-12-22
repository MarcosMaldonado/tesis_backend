<?php
namespace Tests\Feature;
use App\Models\{Comunidad,MovimientoSuscripcion,Plan,Suscripcion,UnidadComunidad,User};
use App\Services\{AuditService,SubscriptionService as SaaS};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;
class SubscriptionsTest extends TestCase {
    use RefreshDatabase;
    private User $admin;private User $super;private User $neighbor;
    protected function setUp():void {
        parent::setUp();$this->seed();Queue::fake();
        $this->admin=User::where('email','admin@gestionincidencias.test')->firstOrFail();
        $this->super=User::where('email','super@gestionincidencias.test')->firstOrFail();
        $this->neighbor=User::where('email','vecino@gestionincidencias.test')->firstOrFail();Sanctum::actingAs($this->admin);
    }
    private function url():string{return '/api/comunidades/'.$this->admin->comunidad_id;}
    private function plan(string $code='basico'):Plan{return Plan::where('codigo',$code)->firstOrFail();}
    private function action(string $action='contratar',?string $plan='basico',?array $override=null) {
        $s=SaaS::current($this->admin->comunidad_id);
        return $this->postJson($this->url().'/suscripcion',[...['accion'=>$action,'plan_id'=>$plan?$this->plan($plan)->id_plan:null,
            'version'=>$s?->version,'solicitud_id'=>(string)Str::uuid(),'confirmar'=>true],...($override??[])]);
    }
    private function units(int $count):void {
        for($i=1;$i<=$count;$i++)UnidadComunidad::create(['comunidad_id'=>$this->admin->comunidad_id,'codigo'=>'U'.$i]);
    }
    public function test_fixed_catalog_and_legacy_are_separate_and_only_managers_can_read():void {
        $this->getJson('/api/planes')->assertOk()->assertJsonCount(3)->assertJsonPath('0.precio_mensual','15.00')->assertJsonPath('1.precio_mensual','30.00')->assertJsonPath('2.precio_mensual','50.00')->assertJsonPath('2.limite_unidades',null)->assertJsonPath('0.moneda','USD');
        $this->getJson($this->url().'/suscripcion')->assertOk()->assertJsonPath('suscripcion',null)->assertJsonPath('modo_demo',true);
        $this->assertDatabaseHas('planes',['nombre'=>'Comunidad','precio_mensual'=>149000]);
        $this->postJson('/api/planes',['nombre'=>'Otro'])->assertStatus(405);
        $this->getJson('/api/suscripciones')->assertForbidden();
        Sanctum::actingAs($this->neighbor);$this->getJson('/api/planes')->assertForbidden();$this->getJson($this->url().'/suscripcion')->assertForbidden();
    }
    public function test_reference_prices_are_available_in_both_manager_profiles_without_gateway_credentials():void {
        config(['services.adamspay.sandbox.usd_pyg_rate'=>'6500']);
        $this->getJson('/api/planes')->assertOk()->assertJsonPath('0.precio_mensual','15.00')->assertJsonPath('0.referencia_pyg.monto','97500.00')
            ->assertJsonPath('1.referencia_pyg.monto','195000.00')->assertJsonPath('2.referencia_pyg.monto','325000.00')
            ->assertJsonPath('0.referencia_pyg.tasa_usd_pyg','6500')->assertJsonMissingPath('0.comunidades_contratadas');
        $this->action()->assertOk()->assertJsonPath('referencia_pyg.monto','97500.00');
        $this->getJson($this->url().'/suscripcion')->assertOk()->assertJsonPath('suscripcion.referencia_pyg.monto','97500.00')->assertJsonPath('pago_renovacion.listo',false);
        $this->getJson('/api/comunidades')->assertOk()->assertJsonPath('data.0.plan_mensual.referencia_pyg.monto','97500.00');
        Sanctum::actingAs($this->super);
        $this->getJson('/api/planes')->assertOk()->assertJsonPath('2.referencia_pyg.monto','325000.00')->assertJsonPath('0.comunidades_contratadas',1);
        $this->getJson('/api/suscripciones')->assertOk()->assertJsonPath('data.0.referencia_pyg.monto','97500.00');
        $this->assertDatabaseHas('planes',['codigo'=>'basico','precio_mensual'=>'15.00','moneda'=>'USD']);
    }
    public function test_contract_records_actor_usage_and_super_can_see_who_subscribed():void {
        $this->units(5);$s=$this->action()->assertOk()->assertJsonPath('contratante.id_usuario',$this->admin->id_usuario)->assertJsonPath('uso.porcentaje_usado',25)->assertJsonPath('uso.disponibles',15)->assertJsonPath('precio_mensual','15.00')->assertJsonPath('estado','activa');
        $this->assertSame(SaaS::today()->addMonthNoOverflow()->format('Y-m-d'),$s->json('fecha_fin'));
        $this->getJson($this->url().'/suscripcion/historial')->assertOk()->assertJsonPath('data.0.accion','contratar')->assertJsonPath('data.0.actor.nombre',$this->admin->nombre)->assertDontSee('huella_solicitud');
        Sanctum::actingAs($this->super);$this->getJson('/api/suscripciones')->assertOk()->assertJsonPath('data.0.comunidad.id_comunidad',$this->admin->comunidad_id)->assertJsonPath('data.0.contratante.nombre',$this->admin->nombre);
        $this->getJson('/api/planes')->assertJsonPath('0.comunidades_contratadas',1);
        $this->getJson('/api/auditoria?entidad=suscripcion')->assertOk()->assertJsonPath('data.0.accion','saas_contratar');
        $this->assertDatabaseHas('bitacora_auditorias',['entidad'=>'suscripcion','accion'=>'saas_contratar','comunidad_id'=>$this->admin->comunidad_id]);
    }
    public function test_exact_retry_is_idempotent_changed_payload_or_stale_version_conflicts():void {
        $nonce=(string)Str::uuid();$this->action(override:['solicitud_id'=>$nonce])->assertOk();
        $this->action(override:['solicitud_id'=>$nonce,'version'=>null])->assertOk();
        $this->assertSame(1,MovimientoSuscripcion::count());
        $this->action('cambiar_plan','profesional',['solicitud_id'=>$nonce])->assertConflict();
        $this->action('cambiar_plan','profesional',['version'=>99])->assertConflict();
        $this->action('cambiar_plan','profesional')->assertOk()->assertJsonPath('precio_mensual','30.00')->assertJsonPath('version',2);
        $this->action('cambiar_plan','profesional')->assertConflict();
    }
    public function test_only_superadmin_receives_global_subscription_counts_in_plan_catalog():void {
        $this->action()->assertOk();
        $this->getJson('/api/planes')->assertOk()->assertJsonCount(3)->assertJsonPath('0.precio_mensual','15.00')
            ->assertJsonMissingPath('0.comunidades_contratadas')->assertJsonMissingPath('1.comunidades_contratadas')
            ->assertJsonMissingPath('2.comunidades_contratadas');
        Sanctum::actingAs($this->super);
        $this->getJson('/api/planes')->assertOk()->assertJsonPath('0.comunidades_contratadas',1)
            ->assertJsonPath('1.comunidades_contratadas',0)->assertJsonPath('2.comunidades_contratadas',0);
    }
    public function test_community_list_shows_monthly_saas_not_legacy_price_and_keeps_scope():void {
        $this->getJson('/api/comunidades')->assertOk()->assertJsonPath('data.0.plan_mensual',null)->assertDontSee('149000');
        $this->action()->assertOk();
        $this->getJson('/api/comunidades')->assertOk()->assertJsonCount(1,'data')->assertJsonPath('data.0.plan_mensual.nombre','Básico')
            ->assertJsonPath('data.0.plan_mensual.precio_mensual','15.00')->assertJsonPath('data.0.plan_mensual.moneda','USD')
            ->assertJsonPath('data.0.plan_mensual.estado','activa')->assertJsonMissingPath('data.0.suscripcion_saas')
            ->assertJsonMissingPath('data.0.plan_mensual.contratante');
        $this->getJson($this->url())->assertOk()->assertJsonPath('plan_mensual.nombre','Básico');
        Comunidad::create(['nombre'=>'Zeta sin plan','direccion'=>'Calle','ciudad'=>'Asunción']);
        $this->getJson('/api/comunidades')->assertJsonCount(1,'data');
        Sanctum::actingAs($this->super);
        $this->getJson('/api/comunidades')->assertOk()->assertJsonCount(2,'data')->assertJsonPath('data.1.plan_mensual',null);
    }
    public function test_community_plan_summary_reflects_expiry_and_cancelled_status():void {
        $this->action()->assertOk();$s=SaaS::current($this->admin->comunidad_id);
        $this->travelTo(\Carbon\Carbon::parse($s->fecha_fin->format('Y-m-d').' 00:00:00','America/Asuncion'));
        $this->getJson('/api/comunidades')->assertOk()->assertJsonPath('data.0.plan_mensual.estado','vencida');
        $this->action('cancelar',null)->assertOk();
        $this->getJson('/api/comunidades')->assertOk()->assertJsonPath('data.0.plan_mensual.estado','cancelada');$this->travelBack();
    }
    public function test_unit_limit_cannot_be_bypassed_with_create_reactivation_or_downgrade():void {
        $this->units(20);$this->action()->assertOk();
        $this->postJson($this->url().'/unidades',['codigo'=>'U21'])->assertUnprocessable();
        $this->action('cambiar_plan','profesional')->assertOk();
        $id=$this->postJson($this->url().'/unidades',['codigo'=>' u21 '])->assertCreated()->assertJsonPath('codigo','U21')->json('id');
        $this->postJson($this->url().'/unidades',['codigo'=>'U21'])->assertConflict();
        $this->action('cambiar_plan','basico')->assertUnprocessable();
        $this->patchJson($this->url().'/unidades/'.$id,['activa'=>false])->assertOk();$this->action('cambiar_plan','basico')->assertOk();
        $this->patchJson($this->url().'/unidades/'.$id,['activa'=>true])->assertUnprocessable();
        $this->assertSame(21,UnidadComunidad::count());$this->assertSame(20,SaaS::units($this->admin->comunidad_id));
    }
    public function test_enterprise_has_no_invented_ceiling_or_percentage():void {
        $this->units(120);$this->action(plan:'empresarial')->assertOk()->assertJsonPath('uso.registradas',120)->assertJsonPath('uso.sin_tope',true)->assertJsonPath('uso.porcentaje_usado',null)->assertJsonPath('uso.disponibles',null)->assertJsonPath('precio_mensual','50.00');
        $this->postJson($this->url().'/unidades',['codigo'=>'U121'])->assertCreated();
        $this->action('cambiar_plan','profesional')->assertUnprocessable();
    }
    public function test_month_end_expiry_and_renewal_preserve_access_to_subscription():void {
        $this->travelTo(\Carbon\Carbon::parse('2027-01-31 12:00:00','America/Asuncion'));
        $this->action()->assertOk()->assertJsonPath('fecha_fin','2027-02-28');
        $this->travelTo(\Carbon\Carbon::parse('2027-02-28 00:00:00','America/Asuncion'));
        $this->getJson($this->url().'/suscripcion')->assertJsonPath('suscripcion.estado','vencida');
        $this->postJson($this->url().'/unidades',['codigo'=>'A'])->assertUnprocessable();
        $this->postJson('/api/incidencias',['titulo'=>'Nueva','descripcion'=>'No crear con plan vencido','prioridad'=>'baja'])->assertUnprocessable();
        $this->postJson('/api/invitaciones',[])->assertUnprocessable();
        $this->postJson('/api/usuarios',['nombre'=>'Nuevo','email'=>'nuevo@example.test','password'=>'Test2026!','password_confirmation'=>'Test2026!'])->assertUnprocessable();
        $this->action('renovar')->assertOk()->assertJsonPath('fecha_fin','2027-03-28')->assertJsonPath('estado','activa');
        $this->postJson($this->url().'/unidades',['codigo'=>'A'])->assertCreated();$this->travelBack();
    }
    public function test_early_renewal_extends_not_restarts_and_cancel_preserves_history():void {
        $end=$this->action()->assertOk()->json('fecha_fin');
        $this->action('renovar')->assertOk()->assertJsonPath('fecha_fin',\Carbon\CarbonImmutable::parse($end)->addMonthNoOverflow()->format('Y-m-d'));
        $this->action('cancelar',null)->assertOk()->assertJsonPath('estado','cancelada');
        $this->action('renovar')->assertUnprocessable();
        $this->action()->assertOk()->assertJsonPath('estado','activa');$this->assertSame(4,MovimientoSuscripcion::count());
    }
    public function test_scope_super_suspension_and_unit_ownership_are_enforced():void {
        $other=Comunidad::create(['nombre'=>'Ajena','direccion'=>'Calle','ciudad'=>'Asunción']);
        $this->getJson('/api/comunidades/'.$other->id_comunidad.'/suscripcion')->assertForbidden();
        $this->postJson('/api/comunidades/'.$other->id_comunidad.'/suscripcion',[])->assertForbidden();
        $this->postJson('/api/comunidades/'.$other->id_comunidad.'/unidades',['codigo'=>'A'])->assertForbidden();
        $this->action()->assertOk();$this->action('suspender',null)->assertForbidden();
        Sanctum::actingAs($this->super);$this->action('suspender',null)->assertOk()->assertJsonPath('estado','suspendida');
        $this->postJson($this->url().'/unidades',['codigo'=>'A'])->assertUnprocessable();
        $this->action('reactivar',null)->assertOk()->assertJsonPath('estado','activa');
        $unit=UnidadComunidad::create(['comunidad_id'=>$other->id_comunidad,'codigo'=>'Otro']);
        $this->patchJson($this->url().'/unidades/'.$unit->id,['activa'=>false])->assertNotFound();
    }
    public function test_audit_failure_rolls_back_contract_and_units():void {
        $this->mock(AuditService::class,fn($m)=>$m->shouldReceive('record')->andThrow(new \RuntimeException('Fallo QA')));
        $this->withoutExceptionHandling();$caught=0;
        try{$this->action();}catch(\RuntimeException $e){$caught++;}
        try{$this->postJson($this->url().'/unidades',['codigo'=>'A']);}catch(\RuntimeException $e){$caught++;}
        $this->assertSame(2,$caught);$this->assertNull(SaaS::current($this->admin->comunidad_id));$this->assertSame(0,MovimientoSuscripcion::count());$this->assertSame(0,UnidadComunidad::count());
    }
}
