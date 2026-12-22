<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up():void {
        Schema::create('ordenes_saas',function(Blueprint $t){
            $t->uuid('id')->primary();$t->uuid('solicitud_id')->unique();$t->string('clave_abierta',80)->nullable()->unique();
            $t->foreignId('comunidad_id')->constrained('comunidades','id_comunidad');
            $t->foreignId('suscripcion_id')->constrained('suscripciones','id_suscripcion');
            $t->foreignId('solicitante_id')->constrained('usuarios','id_usuario');$t->foreignId('plan_id')->constrained('planes','id_plan');
            $t->unsignedInteger('version_suscripcion');$t->string('moneda',3);$t->decimal('monto',14,2);$t->decimal('precio_usd',14,2);
            $t->decimal('tasa_usd_pyg',14,4)->nullable();$t->string('estado',30)->default('creando');$t->text('url_pago')->nullable();
            $t->timestamp('expira_en');$t->timestamp('pagado_en')->nullable();$t->timestamp('renovado_en')->nullable();
            $t->date('vencimiento_anterior')->nullable();$t->date('vencimiento_nuevo')->nullable();$t->string('incidencia',120)->nullable();$t->timestamps();
        });
        Schema::create('eventos_adams_saas',function(Blueprint $t){
            $t->id();$t->string('evento_id',120)->unique();$t->uuid('orden_id');$t->foreign('orden_id')->references('id')->on('ordenes_saas');
            $t->string('huella',64);$t->timestamps();
        });
    }
    public function down():void {Schema::dropIfExists('eventos_adams_saas');Schema::dropIfExists('ordenes_saas');}
};
