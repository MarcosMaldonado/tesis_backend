<?php

namespace Tests\Feature;

use App\Models\Incidencia;
use App\Models\Proveedor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ApiSmokeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_demo_user_can_login_and_list_incidents(): void
    {
        $login = $this->postJson('/api/auth/login', [
            'email' => 'admin@gestionincidencias.test',
            'password' => 'Demo2026!',
        ])->assertOk();

        $this->withToken($login->json('token'))
            ->getJson('/api/incidencias')
            ->assertOk()
            ->assertJsonStructure(['data']);
    }

    public function test_admin_and_superadmin_can_assign_a_provider(): void
    {
        $incidencia = Incidencia::whereNull('proveedor_id')->firstOrFail();
        $proveedor = Proveedor::firstOrFail();

        foreach (['admin@gestionincidencias.test', 'super@gestionincidencias.test'] as $email) {
            $login = $this->postJson('/api/auth/login', [
                'email' => $email,
                'password' => 'Demo2026!',
            ])->assertOk();

            $this->withToken($login->json('token'))
                ->patchJson("/api/incidencias/{$incidencia->id_incidencia}/asignar", [
                    'proveedor_id' => $proveedor->id_proveedor,
                ])
                ->assertOk()
                ->assertJsonPath('proveedor.id_proveedor', $proveedor->id_proveedor);

            $incidencia->update([
                'proveedor_id' => null,
                'estado_actual' => 'pendiente',
                'fecha_asignacion' => null,
            ]);
        }
    }

    public function test_webhook_rejects_invalid_signature_when_mock_disabled(): void
    {
        config([
            'services.adamspay.mock' => false,
            'services.adamspay.webhook_secret' => 'secret',
        ]);

        $this->postJson('/api/webhooks/adamspay', ['debt_id' => 'x'])
            ->assertUnauthorized();
    }
}
