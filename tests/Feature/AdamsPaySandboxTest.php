<?php
namespace Tests\Feature;
use App\Models\{Comunidad,MovimientoSuscripcion,OrdenSaas,Plan,Suscripcion,User};
use App\Services\{AdamsPaySandbox,AuditService,SubscriptionService as SaaS};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\{DB,Http,Queue};
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdamsPaySandboxTest extends TestCase {
    use RefreshDatabase;
    private User $admin;private array $remote=[];private string $pay='pending';private string $state='active';private bool $timeout=false;private int $posts=0;
    private ?string $badAmount=null;private ?string $badCurrency=null;private ?string $badUrl=null;
    private bool $rejectCreation=false;
    private bool $sixDecimals=false;private ?string $badPaid=null;
    protected function setUp():void {
        parent::setUp();$this->seed();Queue::fake();$this->admin=User::where('email','admin@gestionincidencias.test')->firstOrFail();Sanctum::actingAs($this->admin);
        $this->postJson($this->base().'/suscripcion',['accion'=>'contratar','plan_id'=>Plan::where('codigo','basico')->value('id_plan'),
            'version'=>null,'solicitud_id'=>(string)Str::uuid(),'confirmar'=>true])->assertOk();
        config(['services.adamspay.sandbox.enabled'=>true,'services.adamspay.sandbox.api_key'=>'sandbox-test-key',
            'services.adamspay.sandbox.app_secret'=>'sandbox-test-secret','services.adamspay.sandbox.app_id'=>'website',
            'services.adamspay.sandbox.merchant_id'=>'demo-merchant','services.adamspay.sandbox.environment'=>'test',
            'services.adamspay.sandbox.currency'=>'USD','services.adamspay.sandbox.usd_pyg_rate'=>null]);
        Http::preventStrayRequests();
        Http::fake(function($request){
            $prefix='https://staging.adamspay.com/api/v1/debts';
            if($request->method()==='POST' && $request->url()===$prefix){
                // Real staging rejects x-if-exists:false; do not let a permissive fake hide it again.
                if($request->hasHeader('x-if-exists'))return Http::response(['meta'=>['status'=>'error','code'=>'bad_param.meta.if-exists']],400);
                $this->posts++;
                $debt=$request['debt'];
                if($this->rejectCreation)return Http::response(['meta'=>['status'=>'error']],400);
                $this->remote[$debt['docId']]=$debt;
                if($this->timeout){$this->timeout=false;throw new ConnectionException('Timeout QA');}
                return Http::response(['meta'=>['status'=>'success'],'debt'=>$this->debt($debt)],201);
            }
            if($request->method()==='GET' && str_starts_with($request->url(),$prefix.'/')){
                $id=rawurldecode(substr($request->url(),strlen($prefix)+1));
                return isset($this->remote[$id])?Http::response(['meta'=>['status'=>'success'],'debt'=>$this->debt($this->remote[$id])]):Http::response(['meta'=>['status'=>'error']],404);
            }
            return Http::response([],500);
        });
    }
    private function base():string{return '/api/comunidades/'.$this->admin->comunidad_id;}
    public function test_rejected_usd_attempt_is_preserved_and_only_absent_debt_can_be_discarded_before_pyg_checkout():void {
        $this->rejectCreation=true;$this->checkout()->assertStatus(502);$old=OrdenSaas::firstOrFail();
        config(['services.adamspay.sandbox.currency'=>'PYG','services.adamspay.sandbox.usd_pyg_rate'=>'6500']);
        $this->checkout()->assertConflict();
        $url='/api/saas/cobros/'.$old->id.'/descartar-no-creada';
        $this->postJson($url,[])->assertUnprocessable();
        $this->postJson($url,['confirmar'=>true])->assertOk()->assertJsonPath('estado','cancelado')->assertJsonPath('moneda','USD')->assertJsonPath('monto','15.00');
        $this->postJson($url,['confirmar'=>true])->assertOk();$this->assertNull($old->fresh()->clave_abierta);
        $this->assertDatabaseCount('ordenes_saas',1);$this->assertSame(1,$this->current()->version);
        $this->assertSame(1,DB::table('bitacora_auditorias')->where('accion','saas_descartar_intento')->count());
        $this->rejectCreation=false;
        $id=$this->checkout()->assertOk()->assertJsonPath('moneda','PYG')->assertJsonPath('monto','97500.00')->assertJsonPath('tasa_usd_pyg','6500.0000')->json('id');
        $this->assertNotSame($old->id,$id);$this->assertCount(1,$this->remote);
        $this->travel(61)->seconds(); // Keep the real rate limiter enabled throughout this multi-step recovery.
        $this->pay='paid';$this->postJson('/api/saas/cobros/'.$id.'/consultar')->assertOk()->assertJsonPath('estado','pagado');
        $this->postJson('/api/saas/cobros/'.$id.'/consultar')->assertOk();$this->assertSame(2,$this->current()->version);
        $this->assertSame('15.00',$old->fresh()->monto);
    }
    public function test_uncertain_creation_that_exists_remotely_cannot_be_discarded():void {
        $this->timeout=true;$this->checkout()->assertStatus(503);$order=OrdenSaas::firstOrFail();
        $this->postJson('/api/saas/cobros/'.$order->id.'/descartar-no-creada',['confirmar'=>true])->assertConflict();
        $this->assertSame('creando',$order->fresh()->estado);$this->assertNotNull($order->fresh()->clave_abierta);
        $this->assertSame(1,$this->current()->version);$this->assertSame(1,$this->posts);
    }
    public function test_discard_cannot_race_a_remote_creation_or_skip_audit():void {
        $this->rejectCreation=true;$this->checkout()->assertStatus(502);$o=OrdenSaas::firstOrFail();
        $lock=\Illuminate\Support\Facades\Cache::lock('saas-order:'.$o->id,90);$this->assertTrue($lock->get());
        try{$this->postJson('/api/saas/cobros/'.$o->id.'/descartar-no-creada',['confirmar'=>true])->assertStatus(423);}
        finally{$lock->release();}
        $this->mock(AuditService::class,fn($m)=>$m->shouldReceive('record')->andThrow(new \RuntimeException('QA discard audit')));
        $this->withoutExceptionHandling();
        try{$this->postJson('/api/saas/cobros/'.$o->id.'/descartar-no-creada',['confirmar'=>true]);$this->fail('Debe fallar auditoría.');}
        catch(\RuntimeException $e){$this->assertSame('QA discard audit',$e->getMessage());}
        $this->assertSame('creando',$o->fresh()->estado);$this->assertNotNull($o->fresh()->clave_abierta);
    }
    private function current():Suscripcion{return SaaS::current($this->admin->comunidad_id);}
    private function checkout(?string $nonce=null){
        $config=app(AdamsPaySandbox::class)->configuration();$quote=$config['listo']?app(AdamsPaySandbox::class)->quote($this->current()):['moneda'=>'USD','monto'=>'15.00'];
        return $this->postJson($this->base().'/suscripcion/checkout',['version'=>$this->current()->version,'solicitud_id'=>$nonce??(string)Str::uuid(),'confirmar'=>true,
            'moneda_confirmada'=>$quote['moneda'],'monto_confirmado'=>$quote['monto']]);
    }
    private function debt(array $debt):array {
        $value=$this->badAmount??($this->sixDecimals?bcadd($debt['amount']['value'],'0',6):$debt['amount']['value']);
        return [...$debt,'amount'=>['currency'=>$this->badCurrency??$debt['amount']['currency'],'value'=>$value,
            'paid'=>$this->badPaid??($this->pay==='paid'?$value:'0.000000')],
            'payStatus'=>['status'=>$this->pay],'objStatus'=>['status'=>$this->state],
            'payUrl'=>$this->badUrl??'https://staging.adamspay.com/pay/demo/debt/'.$debt['docId']];
    }
    private function event(string $id,array $changes=[]):array{return ['notify'=>['id'=>(string)Str::uuid(),'type'=>'debtStatus','version'=>1,
        'app'=>'website','merchant'=>'demo-merchant','env'=>'test',...$changes],'debt'=>['docId'=>$id,'payStatus'=>['status'=>'paid']]];}
    private function notify(array $event,bool $valid=true){
        $body=json_encode($event);$hash=$valid?md5('adams'.$body.'sandbox-test-secret'):str_repeat('0',32);
        return $this->call('POST','/api/webhooks/adamspay/saas-pruebas',[],[],[],['CONTENT_TYPE'=>'application/json','HTTP_ACCEPT'=>'application/json',
            'HTTP_X_ADAMS_NOTIFY_APP'=>'website','HTTP_X_ADAMS_NOTIFY_HASH'=>$hash],$body);
    }
    public function test_pending_order_uses_real_api_contract_without_renewing_and_reuses_one_debt():void {
        $end=$this->current()->fecha_fin->format('Y-m-d');$nonce=(string)Str::uuid();
        $id=$this->checkout($nonce)->assertOk()->assertJsonPath('estado','pendiente')->assertJsonPath('moneda','USD')->assertJsonPath('monto','15.00')->json('id');
        $this->checkout($nonce)->assertOk()->assertJsonPath('id',$id);$this->checkout()->assertOk()->assertJsonPath('id',$id);
        $this->assertSame(1,OrdenSaas::count());$this->assertCount(1,$this->remote);
        Http::assertSent(fn($r)=>$r->method()==='POST' && $r->hasHeader('apikey','sandbox-test-key') && !$r->hasHeader('Authorization') && !$r->hasHeader('x-if-exists')
            && $r['debt']['docId']===$id && isset($r['debt']['validPeriod']['start'],$r['debt']['validPeriod']['end']));
        $this->getJson('/api/saas/cobros/'.$id.'?paid=true')->assertOk()->assertJsonPath('estado','pendiente');
        $this->assertSame($end,$this->current()->fecha_fin->format('Y-m-d'));
        $this->postJson($this->base().'/suscripcion',['accion'=>'renovar','version'=>1,'solicitud_id'=>(string)Str::uuid(),'confirmar'=>true])->assertUnprocessable();
    }
    public function test_server_consultation_renews_exactly_once_after_canonical_paid_status():void {
        $end=$this->current()->fecha_fin->copy();$id=$this->checkout()->assertOk()->json('id');$this->pay='paid';
        $expected=$end->addMonthNoOverflow()->format('Y-m-d');
        $this->postJson('/api/saas/cobros/'.$id.'/consultar')->assertOk()->assertJsonPath('estado','pagado');
        $this->postJson('/api/saas/cobros/'.$id.'/consultar')->assertOk();
        $this->assertSame($expected,$this->current()->fecha_fin->format('Y-m-d'));$this->assertSame(2,$this->current()->version);
        $this->assertSame(1,MovimientoSuscripcion::where('accion','renovar_adams_pruebas')->count());
    }
    public function test_actual_six_decimal_pyg_response_is_compared_exactly_without_truncating_differences():void {
        config(['services.adamspay.sandbox.currency'=>'PYG','services.adamspay.sandbox.usd_pyg_rate'=>'6500']);$this->sixDecimals=true;
        $id=$this->checkout()->assertOk()->assertJsonPath('monto','97500.00')->json('id');$this->pay='paid';
        $this->badPaid='97500.000001';$this->postJson('/api/saas/cobros/'.$id.'/consultar')->assertUnprocessable();
        $this->badPaid=null;$this->badAmount='97500.000001';$this->postJson('/api/saas/cobros/'.$id.'/consultar')->assertUnprocessable();
        $this->assertSame(1,$this->current()->version);
        $this->badAmount=null;$this->postJson('/api/saas/cobros/'.$id.'/consultar')->assertOk()->assertJsonPath('estado','pagado');
        $this->postJson('/api/saas/cobros/'.$id.'/consultar')->assertOk();$this->assertSame(2,$this->current()->version);
        $this->assertSame(1,$this->posts);$this->assertSame(1,MovimientoSuscripcion::where('accion','renovar_adams_pruebas')->count());
    }
    public function test_signed_notification_is_not_enough_without_confirmed_remote_payment():void {
        $id=$this->checkout()->assertOk()->json('id');$end=$this->current()->fecha_fin->format('Y-m-d');
        $event=$this->event($id);$this->notify($event)->assertOk();$this->notify($event)->assertOk();
        $this->assertSame($end,$this->current()->fecha_fin->format('Y-m-d'));$this->assertSame(1,DB::table('eventos_adams_saas')->count());
        $this->pay='paid';$paidEvent=$this->event($id);$this->notify($paidEvent)->assertOk();$this->notify($paidEvent)->assertOk();
        $this->assertSame(2,$this->current()->version);$this->assertSame(1,MovimientoSuscripcion::where('accion','renovar_adams_pruebas')->count());
    }
    public function test_webhook_rejects_invalid_origin_environment_and_changed_duplicate():void {
        $id=$this->checkout()->assertOk()->json('id');
        $this->notify($this->event($id),false)->assertUnauthorized();
        foreach([['app'=>'other'],['merchant'=>'other'],['env'=>'production']] as $change)$this->notify($this->event($id,$change))->assertUnauthorized();
        $event=$this->event($id);$this->notify($event)->assertOk();$event['debt']['payStatus']['status']='pending';$this->notify($event)->assertConflict();
        $this->assertSame(1,$this->current()->version);
    }
    public function test_mismatch_or_external_payment_url_does_not_renew():void {
        $id=$this->checkout()->assertOk()->json('id');$this->pay='paid';
        $this->badAmount='99.00';$this->postJson('/api/saas/cobros/'.$id.'/consultar')->assertUnprocessable();$this->badAmount=null;
        $this->badCurrency='PYG';$this->postJson('/api/saas/cobros/'.$id.'/consultar')->assertUnprocessable();$this->badCurrency=null;
        $this->badUrl='https://checkout.adamspay.com/pay/production';$this->postJson('/api/saas/cobros/'.$id.'/consultar')->assertStatus(502);
        $this->assertSame(1,$this->current()->version);$this->assertNull(OrdenSaas::find($id)->renovado_en);
    }
    public function test_gateway_timeout_recovers_same_document_without_double_post():void {
        $nonce=(string)Str::uuid();$this->timeout=true;$this->checkout($nonce)->assertStatus(503);
        $id=OrdenSaas::firstOrFail()->id;$this->checkout($nonce)->assertOk()->assertJsonPath('id',$id);
        $this->assertCount(1,$this->remote);$this->assertSame(1,OrdenSaas::count());
        $this->assertSame(1,$this->posts);
    }
    public function test_no_cross_community_or_client_price_override_and_disabled_mode_stays_closed():void {
        $id=$this->checkout()->assertOk()->json('id');
        $this->postJson($this->base().'/suscripcion/checkout',['version'=>1,'solicitud_id'=>(string)Str::uuid(),'confirmar'=>true,'monto'=>1])->assertUnprocessable();
        $other=Comunidad::create(['nombre'=>'Ajena','direccion'=>'Calle','ciudad'=>'Asunción']);$user=User::create(['nombre'=>'Otro','email'=>'other@qa.test','password_hash'=>'Test2026!',
            'rol_id'=>$this->admin->rol_id,'comunidad_id'=>$other->id_comunidad]);Sanctum::actingAs($user);
        $this->getJson('/api/saas/cobros/'.$id)->assertForbidden();$this->postJson('/api/saas/cobros/'.$id.'/consultar')->assertForbidden();
        $this->postJson('/api/saas/cobros/'.$id.'/descartar-no-creada',['confirmar'=>true])->assertForbidden();
        Sanctum::actingAs($this->admin);config(['services.adamspay.sandbox.enabled'=>false]);$this->checkout()->assertStatus(503);
        $this->assertSame(1,$this->current()->version);
    }
    public function test_plan_change_during_checkout_requires_review_and_reversal_does_not_remove_time():void {
        $id=$this->checkout()->assertOk()->json('id');
        $this->postJson($this->base().'/suscripcion',['accion'=>'cambiar_plan','plan_id'=>Plan::where('codigo','profesional')->value('id_plan'),'version'=>1,'solicitud_id'=>(string)Str::uuid(),'confirmar'=>true])->assertOk();
        $this->pay='paid';$this->postJson('/api/saas/cobros/'.$id.'/consultar')->assertOk()->assertJsonPath('estado','revision');
        $this->assertNull(OrdenSaas::find($id)->renovado_en);$this->assertSame(2,$this->current()->version);
    }
    public function test_reversal_after_confirmed_renewal_is_flagged_without_second_renewal():void {
        $id=$this->checkout()->assertOk()->json('id');$this->pay='paid';$this->postJson('/api/saas/cobros/'.$id.'/consultar')->assertOk();
        $end=$this->current()->fecha_fin->format('Y-m-d');$this->pay='pending';$this->state='reversed';
        $this->postJson('/api/saas/cobros/'.$id.'/consultar')->assertOk()->assertJsonPath('estado','revision');
        $this->assertSame($end,$this->current()->fecha_fin->format('Y-m-d'));$this->assertSame(2,$this->current()->version);
    }
    public function test_expiration_and_pyg_quote_require_explicit_rate():void {
        config(['services.adamspay.sandbox.currency'=>'PYG']);$this->checkout()->assertStatus(503);$this->assertSame(0,OrdenSaas::count());
        config(['services.adamspay.sandbox.usd_pyg_rate'=>'7000.00']);
        $id=$this->checkout()->assertOk()->assertJsonPath('moneda','PYG')->assertJsonPath('monto','105000.00')->json('id');
        $this->state='expired';$this->postJson('/api/saas/cobros/'.$id.'/consultar')->assertOk()->assertJsonPath('estado','expirado');
        $this->assertNull(OrdenSaas::find($id)->clave_abierta);$this->assertSame(1,$this->current()->version);
    }
    public function test_changed_quote_requires_new_confirmation_and_pending_order_is_not_repriced():void {
        $id=$this->checkout()->assertOk()->json('id');
        $this->postJson($this->base().'/suscripcion/checkout',['version'=>1,'solicitud_id'=>(string)Str::uuid(),'confirmar'=>true,
            'moneda_confirmada'=>'USD','monto_confirmado'=>'1.00'])->assertConflict();
        config(['services.adamspay.sandbox.currency'=>'PYG','services.adamspay.sandbox.usd_pyg_rate'=>'7000.00']);
        $this->checkout()->assertConflict();$this->assertSame('15.00',OrdenSaas::find($id)->monto);$this->assertSame('USD',OrdenSaas::find($id)->moneda);
        $this->assertSame(1,$this->posts);
    }
    public function test_neighbors_and_unknown_signed_events_do_not_trigger_renewals():void {
        $id=$this->checkout()->assertOk()->json('id');
        $neighbor=User::where('email','vecino@gestionincidencias.test')->firstOrFail();Sanctum::actingAs($neighbor);
        $this->getJson('/api/saas/cobros/'.$id)->assertForbidden();$this->postJson('/api/saas/cobros/'.$id.'/consultar')->assertForbidden();
        $this->notify($this->event($id,['type'=>'otherEvent']))->assertOk();
        $this->assertSame(1,$this->current()->version);$this->assertSame(0,DB::table('eventos_adams_saas')->count());
    }
    public function test_failed_audit_rolls_back_renewal_and_keeps_order_retryable():void {
        $id=$this->checkout()->assertOk()->json('id');$this->pay='paid';$this->mock(AuditService::class,fn($m)=>$m->shouldReceive('record')->andThrow(new \RuntimeException('QA audit')));
        $this->withoutExceptionHandling();try{$this->postJson('/api/saas/cobros/'.$id.'/consultar');$this->fail('Debe fallar la auditoría.');}catch(\RuntimeException $e){$this->assertSame('QA audit',$e->getMessage());}
        $this->assertSame(1,$this->current()->version);$this->assertNull(OrdenSaas::find($id)->renovado_en);
    }
    public function test_read_only_probe_works_while_checkout_disabled_and_secrets_are_not_serialized():void {
        $this->getJson($this->base().'/suscripcion')->assertOk()->assertJsonPath('pago_renovacion.listo',true)
            ->assertDontSee('sandbox-test-key')->assertDontSee('sandbox-test-secret');
        config(['services.adamspay.sandbox.enabled'=>false]);
        $result=app(AdamsPaySandbox::class)->probe();$this->assertTrue($result['ok']);$this->assertSame(404,$result['http']);
        $this->assertSame(0,$this->posts);$this->assertCount(0,$this->remote);Http::assertSentCount(1);
    }
}
