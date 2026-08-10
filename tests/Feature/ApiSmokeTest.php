<?php
namespace Tests\Feature;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
class ApiSmokeTest extends TestCase { use RefreshDatabase; protected function setUp():void{parent::setUp();$this->seed();} public function test_demo_user_can_login_and_list_incidents():void{$login=$this->postJson('/api/auth/login',['email'=>'admin@gestionincidencias.test','password'=>'Demo2026!'])->assertOk();$this->withToken($login->json('token'))->getJson('/api/incidencias')->assertOk()->assertJsonStructure(['data']);} public function test_webhook_rejects_invalid_signature_when_mock_disabled():void{config(['services.adamspay.mock'=>false,'services.adamspay.webhook_secret'=>'secret']);$this->postJson('/api/webhooks/adamspay',['debt_id'=>'x'])->assertUnauthorized();} }
