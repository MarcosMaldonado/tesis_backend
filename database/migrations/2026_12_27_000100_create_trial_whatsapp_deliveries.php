<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('envios_whatsapp_prueba', function (Blueprint $table) {
            $table->id();
            $table->foreignId('usuario_id')->nullable()->constrained('usuarios','id_usuario');
            $table->foreignId('incidencia_id')->nullable()->constrained('incidencias','id_incidencia');
            $table->string('evento',40);
            $table->string('clave_evento',64)->unique();
            $table->text('destinatario');
            $table->string('content_sid',34);
            $table->string('estado',32)->default('pendiente')->index();
            $table->string('referencia',34)->nullable()->unique();
            $table->string('codigo_error',40)->nullable();
            $table->unsignedSmallInteger('http_status')->nullable();
            $table->timestamp('solicitado_en')->nullable();
            $table->timestamp('consultado_en')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void { Schema::dropIfExists('envios_whatsapp_prueba'); }
};
