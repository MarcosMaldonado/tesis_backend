<?php

namespace Tests\Feature;

use App\Models\{BitacoraAuditoria,Comunidad,EnvioCorreo,Invitacion,User};
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB,Queue};
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CustomInvitationCodesTest extends TestCase
{
    use RefreshDatabase;
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        Queue::fake();
        $this->admin=User::where('email','admin@gestionincidencias.test')->firstOrFail();
        Sanctum::actingAs($this->admin);
    }

    private function registration(string $code,string $email='new-code@example.test'): array
    {
        return ['codigo'=>$code,'nombre'=>'Vecino código personalizado','email'=>$email,
            'password'=>'Vecino2026!','password_confirmation'=>'Vecino2026!'];
    }

    public function test_custom_code_is_private_bound_expiring_and_consumed_once(): void
    {
        $this->freezeTime();
        $code='Arasy-3B-2026';
        $invite=$this->postJson('/api/invitaciones',['codigo_personalizado'=>'  '.$code.'  ',
            'departamento'=>'3B','dias'=>2,'entrega'=>'codigo'])->assertCreated()->json();
        $this->assertSame($code,$invite['codigo']);
        $this->assertSame(now()->addDays(2)->timestamp,strtotime($invite['invitacion']['vence_en']));
        $this->assertStringEndsWith('/registro#codigo='.$code,$invite['url']);
        $this->assertArrayNotHasKey('codigo_hash',$invite['invitacion']);
        $row=(array)DB::table('invitaciones')->where('id_invitacion',$invite['invitacion']['id_invitacion'])->first();
        $this->assertSame(hash('sha256',$code),$row['codigo_hash']);
        $this->assertStringNotContainsString($code,json_encode($row));
        $this->assertStringNotContainsString($code,BitacoraAuditoria::all()->toJson());
        $this->assertSame(0,EnvioCorreo::count());
        $this->getJson('/api/invitaciones')->assertOk()->assertJsonMissing(['codigo'=>$code]);
        $this->postJson('/api/invitaciones/validar',['codigo'=>strtolower($code)])->assertUnprocessable();
        $this->postJson('/api/invitaciones/validar',['codigo'=>$code])->assertOk()->assertJsonPath('departamento','3B');
        $this->assertNull(Invitacion::findOrFail($invite['invitacion']['id_invitacion'])->usada_en);
        $this->postJson('/api/auth/register',$this->registration($code))->assertCreated()
            ->assertJsonPath('user.comunidad_id',$this->admin->comunidad_id)
            ->assertJsonPath('user.departamento','3B')->assertJsonPath('user.role.nombre','vecino');
        $this->postJson('/api/auth/register',$this->registration($code,'second-code@example.test'))->assertUnprocessable();
        $this->postJson('/api/invitaciones/validar',['codigo'=>$code])->assertUnprocessable();
        $this->assertDatabaseMissing('usuarios',['email'=>'second-code@example.test']);
    }

    public function test_custom_code_rejects_expiry_and_does_not_consume_on_wrong_email(): void
    {
        $code='Arasy-Mail-2026';
        $invite=$this->postJson('/api/invitaciones',['codigo_personalizado'=>$code,'dias'=>1,
            'email'=>'recipient@example.test','entrega'=>'correo'])->assertCreated()->json();
        $mail=EnvioCorreo::where('invitacion_id',$invite['invitacion']['id_invitacion'])->firstOrFail();
        $this->assertSame($invite['url'],$mail->contenido['url']);
        $this->assertStringNotContainsString($code,DB::table('envios_correo')->where('id',$mail->id)->value('contenido'));
        $this->postJson('/api/auth/register',$this->registration($code))->assertUnprocessable();
        $this->assertNull(Invitacion::findOrFail($invite['invitacion']['id_invitacion'])->usada_en);
        $this->travel(1)->days();
        $this->postJson('/api/invitaciones/validar',['codigo'=>$code])->assertUnprocessable();
        $this->postJson('/api/auth/register',$this->registration($code,'recipient@example.test'))->assertUnprocessable();
        $this->assertDatabaseMissing('usuarios',['email'=>'recipient@example.test']);
    }

    public function test_codes_remain_reserved_after_any_lifecycle_state_and_in_other_buildings(): void
    {
        foreach (['available','used','expired','revoked','archived'] as $state) {
            $code='Arasy-Reserved-2026-'.$state;
            $invite=$this->postJson('/api/invitaciones',['codigo_personalizado'=>$code,'entrega'=>'codigo'])->assertCreated()->json();
            $model=Invitacion::findOrFail($invite['invitacion']['id_invitacion']);
            if($state==='used')$model->update(['usada_en'=>now()]);
            if($state==='expired')$model->update(['vence_en'=>now()->subSecond()]);
            if($state==='revoked')$model->update(['revocada_en'=>now()]);
            if($state==='archived')$model->delete();
            $counts=[Invitacion::withTrashed()->count(),EnvioCorreo::count(),BitacoraAuditoria::count()];
            $this->postJson('/api/invitaciones',['codigo_personalizado'=>$code,'email'=>'unused@example.test','entrega'=>'correo'])
                ->assertUnprocessable()->assertJsonValidationErrors('codigo_personalizado');
            $this->assertSame($counts,[Invitacion::withTrashed()->count(),EnvioCorreo::count(),BitacoraAuditoria::count()]);
        }
        $other=Comunidad::create(['nombre'=>'Otra','direccion'=>'Otra','ciudad'=>'Asunción']);
        Sanctum::actingAs(User::where('email','super@gestionincidencias.test')->firstOrFail());
        $this->postJson('/api/invitaciones',['comunidad_id'=>$other->id_comunidad,'codigo_personalizado'=>'Arasy-Reserved-2026-available'])
            ->assertUnprocessable()->assertJsonValidationErrors('codigo_personalizado');
    }

    public function test_invalid_custom_codes_and_expiry_are_rejected_but_blank_stays_random(): void
    {
        foreach (['short12','abcdefghijkl','123456789012','Arasy Code 2026','Arasy_Code_2026','Arasy-Ñ-2026','Arasy-2026-'.str_repeat('X',60)] as $code) {
            $this->postJson('/api/invitaciones',['codigo_personalizado'=>$code])->assertUnprocessable()
                ->assertJsonValidationErrors('codigo_personalizado');
        }
        foreach ([0,31] as $days) {
            $this->postJson('/api/invitaciones',['codigo_personalizado'=>'Arasy-Days-2026','dias'=>$days])
                ->assertUnprocessable()->assertJsonValidationErrors('dias');
        }
        foreach (['',null,'   '] as $blank) {
            $invite=$this->postJson('/api/invitaciones',['codigo_personalizado'=>$blank,'entrega'=>'codigo'])->assertCreated()->json();
            $this->assertSame(40,strlen($invite['codigo']));
        }
    }

    public function test_only_authorized_administration_can_create_custom_codes(): void
    {
        $other=Comunidad::create(['nombre'=>'Otra','direccion'=>'Otra','ciudad'=>'Asunción']);
        $this->postJson('/api/invitaciones',['codigo_personalizado'=>'Arasy-Only-2026','comunidad_id'=>$other->id_comunidad])->assertForbidden();
        foreach (['vecino','proveedor'] as $account) {
            Sanctum::actingAs(User::where('email',$account.'@gestionincidencias.test')->firstOrFail());
            $this->postJson('/api/invitaciones',['codigo_personalizado'=>'Arasy-Only-2026'])->assertForbidden();
        }
        $this->assertSame(0,Invitacion::count());
    }

    public function test_unique_database_index_prevents_duplicate_code_insertions(): void
    {
        $invite=$this->postJson('/api/invitaciones',['codigo_personalizado'=>'Arasy-Index-2026','entrega'=>'codigo'])->assertCreated()->json();
        $duplicate=Invitacion::findOrFail($invite['invitacion']['id_invitacion'])->replicate();
        $this->expectException(QueryException::class);
        $duplicate->save();
    }

    public function test_explicit_custom_choice_accepts_bienvenido_arasy_example_and_consumes_once(): void
    {
        $this->postJson('/api/invitaciones',['tipo_codigo'=>'personalizado','entrega'=>'codigo'])
            ->assertUnprocessable()->assertJsonValidationErrors('codigo_personalizado');
        $this->assertSame(0,Invitacion::count());
        $response=$this->postJson('/api/invitaciones',['tipo_codigo'=>'personalizado','codigo_personalizado'=>'BienvenidoArasy26',
            'entrega'=>'codigo','dias'=>1])->assertCreated()->assertJsonPath('codigo','BienvenidoArasy26')
            ->assertJsonPath('correo','sin_envio');
        $this->postJson('/api/auth/register',$this->registration($response->json('codigo')))->assertCreated();
        $this->postJson('/api/auth/register',$this->registration('BienvenidoArasy26','second-custom@example.test'))->assertUnprocessable();
    }

    public function test_explicit_random_mode_and_conflicting_choices_are_unambiguous(): void
    {
        $response=$this->postJson('/api/invitaciones',['tipo_codigo'=>'aleatorio','entrega'=>'codigo'])->assertCreated();
        $this->assertSame(40,strlen($response->json('codigo')));
        $this->postJson('/api/invitaciones',['tipo_codigo'=>'aleatorio','codigo_personalizado'=>'BienvenidoArasy26'])
            ->assertUnprocessable()->assertJsonValidationErrors('codigo_personalizado');
        $this->postJson('/api/invitaciones',['tipo_codigo'=>'invalid'])->assertUnprocessable()->assertJsonValidationErrors('tipo_codigo');
        $this->assertSame(1,Invitacion::count());
    }
}
