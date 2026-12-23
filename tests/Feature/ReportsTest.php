<?php

namespace Tests\Feature;

use App\Models\{Comunidad, Incidencia, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ReportsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void { parent::setUp();$this->seed();Queue::fake(); }

    public function test_monthly_preview_is_scoped_paginated_and_filtered(): void
    {
        $admin = User::where('email','admin@gestionincidencias.test')->firstOrFail();
        $other = Comunidad::create(['nombre'=>'Ajena','direccion'=>'Otra','ciudad'=>'Asunción']);
        $author = User::create(['nombre'=>'Externo','email'=>'externo@example.test','password_hash'=>'Test2026!', 'rol_id'=>$admin->rol_id,'comunidad_id'=>$other->id_comunidad]);
        Incidencia::create(['titulo'=>'No debe aparecer','descripcion'=>'Ajena','vecino_id'=>$author->id_usuario,'comunidad_id'=>$other->id_comunidad,'fecha_creacion'=>'2026-08-12 12:00:00','prioridad'=>'alta']);
        for($i=0;$i<23;$i++) Incidencia::create(['titulo'=>'Reporte '.$i,'descripcion'=>'Propio','vecino_id'=>$admin->id_usuario,'comunidad_id'=>$admin->comunidad_id,'fecha_creacion'=>'2026-08-15 12:00:00','prioridad'=>'baja']);
        Sanctum::actingAs($admin);
        $this->getJson('/api/reportes/resumen?mes=8&anio=2026&prioridad=baja')->assertOk()->assertJsonPath('resumen.total',23)->assertJsonCount(20,'incidencias.data')->assertDontSee('No debe aparecer');
        $this->getJson('/api/reportes/resumen?mes=8&anio=2026&prioridad=baja&page=2')->assertOk()->assertJsonCount(3,'incidencias.data');
        $this->getJson('/api/reportes/resumen?mes=8&anio=2026&comunidad_id='.$other->id_comunidad)->assertForbidden();
        $this->getJson('/api/reportes/resumen?mes=13')->assertUnprocessable();
        $this->getJson('/api/reportes/resumen?estado=inventado')->assertUnprocessable();
    }

    public function test_pdf_download_is_authorized_and_empty_month_still_generates_pdf(): void
    {
        Sanctum::actingAs(User::where('email','admin@gestionincidencias.test')->firstOrFail());
        $this->getJson('/api/reportes/mensual?mes=1&anio=2001')->assertOk()->assertHeader('Content-Type','application/pdf');
        $this->assertDatabaseHas('bitacora_auditorias',['accion'=>'descargar_informe']);
        $this->getJson('/api/reportes/resumen?mes=1&anio=2001')->assertOk()->assertJsonPath('resumen.total',0)->assertJsonPath('resumen.tiempo_promedio_horas',null);
        Sanctum::actingAs(User::where('email','vecino@gestionincidencias.test')->firstOrFail());
        $this->getJson('/api/reportes/resumen')->assertForbidden();
        $this->getJson('/api/reportes/mensual')->assertForbidden();
    }

    public function test_month_boundaries_use_asuncion_time_and_super_can_choose_a_building(): void
    {
        $admin = User::where('email','admin@gestionincidencias.test')->firstOrFail();
        foreach (['2026-09-01 01:00:00','2026-09-01 04:00:00'] as $date) Incidencia::create([
            'titulo'=>'Límite mensual','descripcion'=>'Zona horaria','vecino_id'=>$admin->id_usuario,
            'comunidad_id'=>$admin->comunidad_id,'fecha_creacion'=>$date,'prioridad'=>'urgente',
        ]);
        Sanctum::actingAs(User::where('email','super@gestionincidencias.test')->firstOrFail());
        $this->getJson('/api/reportes/resumen?mes=9&anio=2026&comunidad_id='.$admin->comunidad_id)->assertOk()->assertJsonPath('resumen.total',1);
    }

    public function test_all_months_uses_the_selected_year_local_boundaries_and_community_permissions(): void
    {
        $neighbor = User::where('email','vecino@gestionincidencias.test')->firstOrFail();
        $other = Comunidad::create(['nombre'=>'Ajena anual','direccion'=>'Otra','ciudad'=>'Asunción']);
        foreach (['2030-01-01 02:59:59','2030-01-01 03:00:00','2030-06-01 12:00:00','2031-01-01 02:59:59','2031-01-01 03:00:00'] as $date) {
            Incidencia::create(['titulo'=>'Límite anual','descripcion'=>'Anual','vecino_id'=>$neighbor->id_usuario,
                'comunidad_id'=>$neighbor->comunidad_id,'fecha_creacion'=>$date,'prioridad'=>'alta']);
        }
        Incidencia::create(['titulo'=>'Otra prioridad','descripcion'=>'Anual','vecino_id'=>$neighbor->id_usuario,
            'comunidad_id'=>$neighbor->comunidad_id,'fecha_creacion'=>'2030-06-01 12:00:00','prioridad'=>'baja']);
        Incidencia::create(['titulo'=>'Fuera del edificio','descripcion'=>'Ajena','vecino_id'=>$neighbor->id_usuario,
            'comunidad_id'=>$other->id_comunidad,'fecha_creacion'=>'2030-06-01 12:00:00','prioridad'=>'alta']);
        Sanctum::actingAs(User::where('email','admin@gestionincidencias.test')->firstOrFail());
        $this->getJson('/api/reportes/resumen?mes=todos&anio=2030&prioridad=alta')->assertOk()
            ->assertJsonPath('periodo.mes',null)->assertJsonPath('periodo.anio',2030)
            ->assertJsonPath('resumen.total',3)->assertDontSee('Fuera del edificio');
        $this->getJson('/api/reportes/resumen?mes=6&anio=2030&prioridad=alta')->assertOk()->assertJsonPath('resumen.total',1);
        $this->getJson('/api/reportes/resumen?mes=todos&anio=2030&comunidad_id='.$other->id_comunidad)->assertForbidden();
        $this->getJson('/api/reportes/mensual?mes=todos&anio=2030')->assertOk()
            ->assertHeader('Content-Type','application/pdf')->assertDownload('informe-2030-todos-los-meses.pdf');
        $this->assertDatabaseHas('bitacora_auditorias',['accion'=>'descargar_informe']);
        Sanctum::actingAs(User::where('email','super@gestionincidencias.test')->firstOrFail());
        $this->getJson('/api/reportes/resumen?mes=todos&anio=2030&prioridad=alta')->assertOk()->assertJsonPath('resumen.total',4);
        foreach (['0','13','all','-1'] as $invalid) $this->getJson('/api/reportes/resumen?mes='.$invalid)->assertUnprocessable();
    }

    public function test_all_months_keeps_pagination_and_default_month_is_unchanged(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2030-08-15 12:00:00','America/Asuncion'));
        $admin = User::where('email','admin@gestionincidencias.test')->firstOrFail();
        for ($i=0;$i<22;$i++) Incidencia::create(['titulo'=>'Anual '.$i,'descripcion'=>'Período','vecino_id'=>$admin->id_usuario,
            'comunidad_id'=>$admin->comunidad_id,'fecha_creacion'=>'2030-02-01 12:00:00']);
        Sanctum::actingAs($admin);
        $this->getJson('/api/reportes/resumen?mes=todos&anio=2030')->assertOk()->assertJsonPath('resumen.total',22)->assertJsonCount(20,'incidencias.data');
        $this->getJson('/api/reportes/resumen?mes=todos&anio=2030&page=2')->assertOk()->assertJsonCount(2,'incidencias.data');
        $this->getJson('/api/reportes/resumen')->assertOk()->assertJsonPath('periodo.mes',8)->assertJsonPath('resumen.total',0);
    }
}
