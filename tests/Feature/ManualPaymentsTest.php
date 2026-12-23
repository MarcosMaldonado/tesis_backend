<?php

namespace Tests\Feature;

use App\Models\{ComprobantePago, Comunidad, Incidencia, Pago, User};
use App\Services\AuditService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\{DB, Queue, Storage};
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Mockery\MockInterface;
use Tests\TestCase;

class ManualPaymentsTest extends TestCase
{
    use RefreshDatabase;
    private User $admin;
    private User $neighbor;

    protected function setUp(): void
    {
        parent::setUp();$this->seed();Queue::fake();Storage::fake('local');config(['filesystems.default'=>'local']);
        $this->admin=User::where('email','admin@gestionincidencias.test')->firstOrFail();
        $this->neighbor=User::where('email','vecino@gestionincidencias.test')->firstOrFail();
    }

    private function budget(bool $neighbor=true): Pago
    {
        Sanctum::actingAs($this->admin);
        $data=['incidencia_id'=>Incidencia::where('comunidad_id',$this->admin->comunidad_id)->firstOrFail()->id_incidencia,
            'concepto'=>'Reparación de prueba','monto'=>150000,'pago_por_vecino'=>$neighbor];
        if ($neighbor) $data['vecino_id']=$this->neighbor->id_usuario;
        $id=$this->postJson('/api/presupuestos',$data)->assertCreated()->assertJsonPath('origen','manual')->json('id_pago');
        return Pago::findOrFail($id);
    }

    private function receipt(Pago $payment,array $extra=[])
    {
        return $this->post('/api/pagos/'.$payment->id_pago.'/registrar',[
            'solicitud_id'=>(string)Str::uuid(),'fecha_declarada'=>now('America/Asuncion')->toDateString(),
            'metodo'=>'transferencia','referencia'=>'QA-123','comprobante'=>UploadedFile::fake()->image('comprobante.jpg'),...$extra,
        ],['Accept'=>'application/json']);
    }
    private function monthly(): Pago
    {
        Sanctum::actingAs($this->admin);
        $id=$this->postJson('/api/mensualidades',['tipo'=>'alquiler','periodo'=>'2026-12','concepto'=>'Alquiler de prueba',
            'monto'=>150000,'pago_por_vecino'=>true,'vecino_id'=>$this->neighbor->id_usuario])->assertCreated()->json('id_pago');
        return Pago::findOrFail($id);
    }

    public function test_only_managers_create_budgets_and_resident_responsibility_is_explicit(): void
    {
        $payment=$this->budget(false);
        $this->assertSame($this->admin->id_usuario,$payment->usuario_id);
        $this->assertFalse($payment->pago_por_vecino);
        Sanctum::actingAs($this->neighbor);
        $this->getJson('/api/presupuestos')->assertForbidden()->assertDontSee('Reparación de prueba');
        $this->getJson('/api/pagos/'.$payment->id_pago.'/detalle')->assertForbidden();
        $this->receipt($payment)->assertForbidden();
        $this->postJson('/api/presupuestos',[])->assertForbidden();
        $owned=$this->budget(true);
        Sanctum::actingAs($this->neighbor);
        $this->getJson('/api/pagos/'.$owned->id_pago.'/detalle')->assertForbidden();
    }
    public function test_neighbor_cannot_read_or_mutate_even_assigned_budgets_or_their_evidence(): void
    {
        $budget=$this->budget();$receiptId=$this->receipt($budget)->assertCreated()->json('comprobantes.0.id');
        Incidencia::whereKey($budget->incidencia_id)->update(['monto_presupuesto'=>150000]);
        Sanctum::actingAs($this->neighbor);
        $this->getJson('/api/presupuestos')->assertForbidden()->assertDontSee('Reparación de prueba');
        $this->getJson('/api/presupuestos?vecino_id='.$this->neighbor->id_usuario)->assertForbidden();
        $this->getJson('/api/pagos/'.$budget->id_pago.'/detalle')->assertForbidden();
        $this->get('/api/comprobantes/'.$receiptId.'/imagen')->assertForbidden();
        $this->receipt($budget)->assertForbidden();
        $this->postJson('/api/pagos/'.$budget->id_pago.'/confirmar-demo')->assertForbidden();
        $this->getJson('/api/pagos/demo/'.$budget->id_deuda_adams)->assertNotFound();
        $this->postJson('/api/pagos',['incidencia_id'=>$budget->incidencia_id,'monto'=>150000])->assertForbidden();
        $this->getJson('/api/pagos')->assertOk()->assertDontSee('Reparación de prueba');
        $this->getJson('/api/dashboard')->assertOk()->assertJsonPath('monto_pendiente',0)->assertJsonPath('monto_pagado',0);
        $this->getJson('/api/incidencias/'.$budget->incidencia_id)->assertOk()->assertJsonMissingPath('monto_presupuesto');
        $list=$this->getJson('/api/incidencias')->assertOk()->json('data');
        foreach($list as $incident)$this->assertArrayNotHasKey('monto_presupuesto',$incident);
        Sanctum::actingAs($this->admin);
        $this->getJson('/api/pagos/'.$budget->id_pago.'/detalle')->assertOk()->assertJsonPath('monto','150000.00');
        $this->getJson('/api/incidencias/'.$budget->incidencia_id)->assertOk()->assertJsonPath('monto_presupuesto','150000.00');
        $this->assertSame(1,ComprobantePago::count());
    }
    public function test_neighbor_financial_lists_and_dashboard_only_include_their_own_monthly_charges(): void
    {
        $budget=$this->budget();$monthly=$this->monthly();
        $other=User::create(['nombre'=>'Otro vecino','email'=>'otro.monthly@example.test','password_hash'=>'Test2026!',
            'rol_id'=>$this->neighbor->rol_id,'comunidad_id'=>$this->admin->comunidad_id]);
        $foreignId=$this->postJson('/api/mensualidades',['tipo'=>'expensa','periodo'=>'2026-12','concepto'=>'Expensa ajena',
            'monto'=>900000,'pago_por_vecino'=>true,'vecino_id'=>$other->id_usuario])->assertCreated()->json('id_pago');
        Sanctum::actingAs($this->neighbor);
        $this->getJson('/api/mensualidades')->assertOk()->assertJsonPath('pagos.total',1)->assertJsonPath('pagos.data.0.id_pago',$monthly->id_pago)
            ->assertJsonPath('resumen.pendiente','150000.00')->assertDontSee('Reparación de prueba')->assertDontSee('Expensa ajena');
        $this->getJson('/api/pagos')->assertOk()->assertJsonCount(1)->assertJsonPath('0.id_pago',$monthly->id_pago);
        $this->getJson('/api/pagos/'.$foreignId.'/detalle')->assertForbidden();
        $this->getJson('/api/pagos/'.$monthly->id_pago.'/detalle')->assertOk()->assertJsonPath('tipo','alquiler');
        $this->getJson('/api/dashboard')->assertOk()->assertJsonPath('monto_pendiente',fn($value)=>bccomp((string)$value,'150000.00',2)===0)->assertJsonPath('monto_pagado',0);
        $this->assertSame('pendiente',$budget->fresh()->estado_pago);
    }

    public function test_receipt_does_not_mark_paid_and_only_administration_can_verify_idempotently(): void
    {
        $payment=$this->monthly();
        Sanctum::actingAs($this->neighbor);
        $response=$this->receipt($payment)->assertCreated()->assertJsonPath('estado_pago','pendiente')->assertJsonPath('comprobantes.0.estado_revision','pendiente');
        $receipt=ComprobantePago::findOrFail($response->json('comprobantes.0.id'));
        $response->assertJsonMissingPath('comprobantes.0.ruta')->assertJsonMissingPath('comprobantes.0.archivo_sha256');
        Storage::disk('local')->assertExists($receipt->ruta);
        $this->get('/api/comprobantes/'.$receipt->id.'/imagen')->assertOk()->assertHeader('Content-Type','image/jpeg');
        $this->patchJson('/api/comprobantes/'.$receipt->id.'/revisar',['decision'=>'verificar'])->assertForbidden();
        $this->postJson('/api/pagos/'.$payment->id_pago.'/confirmar-demo')->assertUnprocessable();
        Sanctum::actingAs($this->admin);
        $this->getJson('/api/mensualidades?estado=por_verificar')->assertOk()->assertJsonPath('resumen.por_verificar',1)->assertJsonPath('pagos.total',1);
        $this->patchJson('/api/comprobantes/'.$receipt->id.'/revisar',['decision'=>'verificar'])->assertOk()->assertJsonPath('estado_pago','pagado')->assertJsonPath('verificado_por_id',$this->admin->id_usuario);
        $verified=$payment->fresh()->verificado_en->toIso8601String();
        $this->travel(1)->hours();
        $this->patchJson('/api/comprobantes/'.$receipt->id.'/revisar',['decision'=>'verificar'])->assertOk();
        $this->assertSame($verified,$payment->fresh()->verificado_en->toIso8601String());
        $this->assertSame(1,DB::table('bitacora_auditorias')->where('accion','verificar_pago')->count());
        $this->receipt($payment)->assertUnprocessable();
    }

    public function test_budget_payer_can_change_only_before_evidence_and_keeps_the_amount(): void
    {
        $payment=$this->budget(false);
        $this->patchJson('/api/presupuestos/'.$payment->id_pago.'/responsable',['pago_por_vecino'=>true,'vecino_id'=>$this->neighbor->id_usuario])->assertOk()->assertJsonPath('usuario_id',$this->neighbor->id_usuario)->assertJsonPath('monto','150000.00');
        Sanctum::actingAs($this->neighbor);
        $this->patchJson('/api/presupuestos/'.$payment->id_pago.'/responsable',['pago_por_vecino'=>false])->assertForbidden();
        $this->receipt($payment->fresh())->assertForbidden();
        Sanctum::actingAs($this->admin);
        $this->receipt($payment->fresh())->assertCreated();
        $this->patchJson('/api/presupuestos/'.$payment->id_pago.'/responsable',['pago_por_vecino'=>false])->assertUnprocessable();
        $this->assertSame($this->neighbor->id_usuario,$payment->fresh()->usuario_id);
    }

    public function test_duplicate_upload_is_idempotent_and_different_request_cannot_replace_pending_evidence(): void
    {
        $payment=$this->monthly();Sanctum::actingAs($this->neighbor);
        $id=(string)Str::uuid();$file=UploadedFile::fake()->image('same.jpg');
        $this->receipt($payment,['solicitud_id'=>$id,'comprobante'=>$file])->assertCreated();
        $this->receipt($payment,['solicitud_id'=>$id,'comprobante'=>$file])->assertOk();
        $this->receipt($payment,['solicitud_id'=>$id,'comprobante'=>UploadedFile::fake()->image('different.png')])->assertConflict();
        $this->receipt($payment)->assertConflict();
        $this->assertSame(1,ComprobantePago::count());$this->assertCount(1,Storage::disk('local')->allFiles());
    }

    public function test_rejection_preserves_receipt_and_allows_new_submission(): void
    {
        $payment=$this->monthly();Sanctum::actingAs($this->neighbor);
        $receiptId=$this->receipt($payment)->assertCreated()->json('comprobantes.0.id');
        Sanctum::actingAs($this->admin);
        $this->patchJson('/api/comprobantes/'.$receiptId.'/revisar',['decision'=>'rechazar'])->assertUnprocessable();
        $this->patchJson('/api/comprobantes/'.$receiptId.'/revisar',['decision'=>'rechazar','motivo'=>'La imagen no permite comprobar el importe.'])->assertOk()->assertJsonPath('estado_pago','pendiente');
        Sanctum::actingAs($this->neighbor);
        $this->receipt($payment)->assertCreated()->assertJsonCount(2,'comprobantes');
        $this->assertSame('rechazado',ComprobantePago::findOrFail($receiptId)->estado_revision);
        $this->assertCount(2,Storage::disk('local')->allFiles());
    }

    public function test_foreign_community_and_other_residents_cannot_read_images_or_review(): void
    {
        $payment=$this->monthly();Sanctum::actingAs($this->neighbor);
        $receiptId=$this->receipt($payment)->assertCreated()->json('comprobantes.0.id');
        $other=Comunidad::create(['nombre'=>'Otro','direccion'=>'Calle','ciudad'=>'Asunción']);
        $foreign=User::create(['nombre'=>'Admin ajeno','email'=>'foreign@example.test','password_hash'=>'Test2026!','rol_id'=>$this->admin->rol_id,'comunidad_id'=>$other->id_comunidad]);
        Sanctum::actingAs($foreign);
        $this->get('/api/comprobantes/'.$receiptId.'/imagen')->assertForbidden();
        $this->patchJson('/api/comprobantes/'.$receiptId.'/revisar',['decision'=>'verificar'])->assertForbidden();
        $this->getJson('/api/presupuestos')->assertOk()->assertJsonPath('pagos.total',0);
        $this->getJson('/api/cobros/vecinos?comunidad_id='.$this->admin->comunidad_id)->assertForbidden();
        $this->assertSame('pendiente',$payment->fresh()->estado_pago);
    }

    public function test_monthly_rent_and_expenses_are_scoped_filtered_and_not_duplicated(): void
    {
        Sanctum::actingAs($this->admin);
        $data=['tipo'=>'alquiler','periodo'=>'2026-12','concepto'=>'Alquiler diciembre','monto'=>1200000,
            'pago_por_vecino'=>true,'vecino_id'=>$this->neighbor->id_usuario,'vencimiento'=>'2026-12-10'];
        $this->postJson('/api/mensualidades',$data)->assertCreated()->assertJsonPath('incidencia_id',null)->assertJsonPath('tipo','alquiler');
        $this->postJson('/api/mensualidades',$data)->assertConflict();
        $this->postJson('/api/mensualidades',[...$data,'tipo'=>'expensa','concepto'=>'Expensas diciembre','monto'=>250000])->assertCreated();
        $this->getJson('/api/mensualidades?periodo=2026-12&estado=pendiente')->assertOk()->assertJsonPath('pagos.total',2)->assertJsonPath('resumen.pendiente','1450000.00');
        $this->getJson('/api/mensualidades?tipo=alquiler')->assertOk()->assertJsonPath('pagos.total',1);
        $this->getJson('/api/presupuestos')->assertOk()->assertDontSee('Alquiler diciembre');
        Sanctum::actingAs($this->neighbor);
        $this->getJson('/api/mensualidades')->assertOk()->assertJsonPath('pagos.total',2);
        $this->postJson('/api/mensualidades',$data)->assertForbidden();
    }

    public function test_invalid_monthly_values_foreign_payer_and_future_payment_dates_are_rejected(): void
    {
        Sanctum::actingAs($this->admin);
        $data=['tipo'=>'alquiler','periodo'=>'2026-13','concepto'=>'Alquiler','monto'=>0,'pago_por_vecino'=>true,'vecino_id'=>$this->admin->id_usuario];
        $this->postJson('/api/mensualidades',$data)->assertUnprocessable();
        $this->postJson('/api/mensualidades',[...$data,'periodo'=>'2026-12','monto'=>100])->assertUnprocessable();
        $this->getJson('/api/mensualidades?periodo=not-a-month')->assertUnprocessable();
        $payment=$this->budget();
        $this->receipt($payment,['fecha_declarada'=>now()->addDays(2)->toDateString()])->assertUnprocessable();
        $this->receipt($payment,['comprobante'=>UploadedFile::fake()->create('invoice.pdf',10,'application/pdf')])->assertUnprocessable();
        $this->receipt($payment,['comprobante'=>UploadedFile::fake()->image('large.jpg')->size(5121)])->assertUnprocessable();
        $this->assertCount(0,Storage::disk('local')->allFiles());
    }

    public function test_failed_receipt_audit_removes_uploaded_object_and_rolls_back_metadata(): void
    {
        $payment=$this->monthly();Sanctum::actingAs($this->neighbor);
        $this->mock(AuditService::class,fn(MockInterface $mock)=>$mock->shouldReceive('record')->andThrow(new \RuntimeException('Audit unavailable')));
        $this->receipt($payment)->assertServerError();
        $this->assertSame(0,ComprobantePago::count());$this->assertCount(0,Storage::disk('local')->allFiles());
    }

    public function test_failed_verification_audit_rolls_back_payment_and_review(): void
    {
        $payment=$this->budget();$receiptId=$this->receipt($payment)->assertCreated()->json('comprobantes.0.id');
        $this->mock(AuditService::class,fn(MockInterface $mock)=>$mock->shouldReceive('record')->andThrow(new \RuntimeException('Audit unavailable')));
        $this->patchJson('/api/comprobantes/'.$receiptId.'/revisar',['decision'=>'verificar'])->assertServerError();
        $this->assertSame('pendiente',$payment->fresh()->estado_pago);
        $this->assertNull($payment->fresh()->verificado_en);
        $this->assertSame('pendiente',ComprobantePago::findOrFail($receiptId)->estado_revision);
    }

    public function test_historical_paid_record_requires_manager_and_reason_without_changing_original_date(): void
    {
        $payment=Pago::where('estado_pago','pagado')->firstOrFail();$date=$payment->fecha_pago->toIso8601String();
        Sanctum::actingAs($this->neighbor);
        $this->patchJson('/api/pagos/'.$payment->id_pago.'/verificar-historico',['motivo'=>'Revisión documental'])->assertForbidden();
        Sanctum::actingAs($this->admin);
        $this->patchJson('/api/pagos/'.$payment->id_pago.'/verificar-historico',[])->assertUnprocessable();
        $this->patchJson('/api/pagos/'.$payment->id_pago.'/verificar-historico',['motivo'=>'Contrastado con el registro original.'])->assertOk()->assertJsonPath('verificado_por_id',$this->admin->id_usuario);
        $this->assertSame($date,$payment->fresh()->fecha_pago->toIso8601String());
    }
}
