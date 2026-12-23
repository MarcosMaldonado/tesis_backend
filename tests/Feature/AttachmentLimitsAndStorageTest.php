<?php

namespace Tests\Feature;

use App\Models\{Archivo, Comunidad, ComprobantePago, Incidencia, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\{Http, Queue, Storage};
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AttachmentLimitsAndStorageTest extends TestCase
{
    use RefreshDatabase;
    private User $neighbor;
    private User $admin;

    protected function setUp():void
    {
        parent::setUp();$this->seed();Queue::fake();Http::preventStrayRequests();
        Storage::fake('local');Storage::fake('aws_s3');config(['filesystems.default'=>'local']);
        $this->neighbor=User::where('email','vecino@gestionincidencias.test')->firstOrFail();
        $this->admin=User::where('email','admin@gestionincidencias.test')->firstOrFail();
        Sanctum::actingAs($this->neighbor);
    }

    private function payload(array $files,int $expected):array
    {
        return ['titulo'=>'Foto del portón','descripcion'=>'Adjunto de prueba','prioridad'=>'media','archivos'=>$files,'cantidad_archivos'=>$expected];
    }

    public function test_create_accepts_five_5mb_images_and_keeps_private_downloads_on_original_disk():void
    {
        $files=array_map(fn($n)=>UploadedFile::fake()->image('evidencia'.$n.'.jpg')->size(5120),range(1,5));
        $response=$this->post('/api/incidencias',$this->payload($files,5),['Accept'=>'application/json'])
            ->assertCreated()->assertJsonCount(5,'archivos');
        foreach ($response->json('archivos') as $item) {
            $file=Archivo::findOrFail($item['id_archivo']);$this->assertSame('local',$file->disco);
            Storage::disk('local')->assertExists($file->ruta);
        }
        $file=Archivo::findOrFail($response->json('archivos.0.id_archivo'));
        config(['filesystems.default'=>'aws_s3']);
        $this->get('/api/archivos/'.$file->id_archivo.'/descargar')->assertOk()->assertHeader('Content-Type','image/jpeg');
        $foreign=Comunidad::create(['nombre'=>'Ajena','direccion'=>'Otra','ciudad'=>'Asunción']);
        $this->neighbor->update(['comunidad_id'=>$foreign->id_comunidad]);Sanctum::actingAs($this->neighbor->fresh());
        $this->get('/api/archivos/'.$file->id_archivo.'/descargar')->assertForbidden();
    }

    public function test_oversized_or_missing_selected_files_do_not_create_silent_photo_less_incidents():void
    {
        $before=Incidencia::count();
        $this->post('/api/incidencias',$this->payload([UploadedFile::fake()->image('large.jpg')->size(5121)],1),['Accept'=>'application/json'])->assertUnprocessable();
        $this->postJson('/api/incidencias',$this->payload([],1))->assertUnprocessable();
        $this->post('/api/incidencias',$this->payload([UploadedFile::fake()->image('missing-other.jpg')],2),['Accept'=>'application/json'])->assertUnprocessable();
        $this->assertSame($before,Incidencia::count());$this->assertDatabaseCount('archivos',0);
        Queue::assertNothingPushed();
        $this->postJson('/api/incidencias',$this->payload([],0))->assertCreated()->assertJsonCount(0,'archivos');
    }

    public function test_add_photos_accepts_5mb_and_records_the_current_disk_without_moving_old_photos():void
    {
        $incident=Incidencia::where('vecino_id',$this->neighbor->id_usuario)->where('estado_actual','!=','cerrado')->firstOrFail();
        $url='/api/incidencias/'.$incident->id_incidencia.'/fotos';
        $this->post($url,['archivos'=>[UploadedFile::fake()->image('local.png')->size(5120)],'cantidad_archivos'=>1],['Accept'=>'application/json'])->assertOk();
        config(['filesystems.default'=>'aws_s3']);
        $this->post($url,['archivos'=>[UploadedFile::fake()->image('aws.png')->size(5120)],'cantidad_archivos'=>1],['Accept'=>'application/json'])->assertOk()->assertJsonCount(2,'archivos');
        $this->assertSame(['local','aws_s3'],$incident->archivos()->orderBy('id_archivo')->pluck('disco')->all());
        foreach ($incident->archivos()->get() as $file) {
            Storage::disk($file->disco)->assertExists($file->ruta);
            $this->get('/api/archivos/'.$file->id_archivo.'/descargar')->assertOk();
        }
        $this->post($url,['archivos'=>[UploadedFile::fake()->image('too-big.png')->size(5121)]],['Accept'=>'application/json'])->assertUnprocessable();
        $this->post($url,['archivos'=>[UploadedFile::fake()->image('partial.png')],'cantidad_archivos'=>2],['Accept'=>'application/json'])->assertUnprocessable();
        $this->assertSame(2,$incident->archivos()->count());
    }

    public function test_payment_receipt_limit_is_5mb_and_old_receipt_stays_readable_after_disk_change():void
    {
        Sanctum::actingAs($this->admin);
        $id=$this->postJson('/api/mensualidades',['tipo'=>'alquiler','periodo'=>'2026-12','concepto'=>'Prueba de evidencia',
            'monto'=>1000,'pago_por_vecino'=>true,'vecino_id'=>$this->neighbor->id_usuario])->assertCreated()->json('id_pago');
        Sanctum::actingAs($this->neighbor);
        $base=['solicitud_id'=>(string)Str::uuid(),'fecha_declarada'=>now('America/Asuncion')->toDateString(),'metodo'=>'transferencia'];
        $url='/api/pagos/'.$id.'/registrar';
        $this->post($url,[...$base,'comprobante'=>UploadedFile::fake()->image('too-large.jpg')->size(5121)],['Accept'=>'application/json'])->assertUnprocessable();
        $response=$this->post($url,[...$base,'comprobante'=>UploadedFile::fake()->image('receipt.jpg')->size(5120)],['Accept'=>'application/json'])->assertCreated();
        $receipt=ComprobantePago::findOrFail($response->json('comprobantes.0.id'));
        $this->assertSame('local',$receipt->disco);Storage::disk('local')->assertExists($receipt->ruta);
        config(['filesystems.default'=>'aws_s3']);
        $this->get('/api/comprobantes/'.$receipt->id.'/imagen')->assertOk();
    }

    public function test_configured_aws_disk_is_independent_of_minio_and_requires_no_public_urls():void
    {
        $aws=config('filesystems.disks.aws_s3');
        $this->assertSame('s3',$aws['driver']);$this->assertNull($aws['endpoint']);
        $this->assertFalse($aws['use_path_style_endpoint']);$this->assertTrue($aws['throw']);
        $this->assertSame('bucket-owner-full-control',$aws['options']['ACL']);
        $this->assertSame('AES256',$aws['options']['ServerSideEncryption']);
        $this->assertNotSame('aws_s3',config('filesystems.default'));Http::assertNothingSent();
    }
}
