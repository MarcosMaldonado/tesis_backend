<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('usuarios', fn (Blueprint $t) => $t->string('departamento', 80)->nullable());
        Schema::create('invitaciones', function (Blueprint $t) {
            $t->id('id_invitacion');
            $t->foreignId('comunidad_id')->constrained('comunidades', 'id_comunidad');
            $t->foreignId('creador_id')->constrained('usuarios', 'id_usuario');
            $t->string('email')->nullable();
            $t->string('departamento', 80)->nullable();
            $t->string('codigo_hash', 64)->unique();
            $t->timestamp('vence_en');
            $t->timestamp('usada_en')->nullable();
            $t->timestamp('revocada_en')->nullable();
            $t->foreignId('usuario_id')->nullable()->constrained('usuarios', 'id_usuario');
            $t->timestamps();
            $t->index(['comunidad_id', 'created_at']);
        });
        Schema::create('envios_correo', function (Blueprint $t) {
            $t->id();
            $t->foreignId('invitacion_id')->nullable()->constrained('invitaciones', 'id_invitacion');
            $t->string('destinatario');
            $t->string('asunto');
            $t->text('contenido');
            $t->string('estado')->default('pendiente');
            $t->unsignedInteger('intentos')->default(0);
            $t->string('proveedor')->nullable();
            $t->string('referencia')->nullable();
            $t->timestamp('enviado_en')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('envios_correo');
        Schema::dropIfExists('invitaciones');
        Schema::table('usuarios', fn (Blueprint $t) => $t->dropColumn('departamento'));
    }
};
