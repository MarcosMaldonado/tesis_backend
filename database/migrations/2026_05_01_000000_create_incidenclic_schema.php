<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('roles', function (Blueprint $table) {
            $table->id('id_rol');
            $table->string('nombre')->unique();
            $table->string('descripcion')->nullable();
            $table->timestamps();
        });
        Schema::create('permisos', function (Blueprint $table) {
            $table->id('id_permiso');
            $table->string('nombre')->unique();
            $table->string('descripcion')->nullable();
            $table->timestamps();
        });
        Schema::create('rol_permiso', function (Blueprint $table) {
            $table->foreignId('rol_id')->constrained('roles', 'id_rol')->cascadeOnDelete();
            $table->foreignId('permiso_id')->constrained('permisos', 'id_permiso')->cascadeOnDelete();
            $table->primary(['rol_id', 'permiso_id']);
        });
        Schema::create('comunidades', function (Blueprint $table) {
            $table->id('id_comunidad');
            $table->string('nombre');
            $table->string('direccion');
            $table->string('ciudad')->default('Asunción');
            $table->string('telefono')->nullable();
            $table->string('email_admin')->nullable();
            $table->string('adams_merchant_id')->nullable();
            $table->text('adams_api_key')->nullable();
            $table->boolean('activa')->default(true);
            $table->timestamps();
        });
        Schema::create('proveedores', function (Blueprint $table) {
            $table->id('id_proveedor');
            $table->string('nombre_completo');
            $table->string('nif_ruc')->unique();
            $table->string('direccion')->nullable();
            $table->string('telefono')->nullable();
            $table->string('email')->nullable();
            $table->string('especialidad');
            $table->decimal('calificacion_promedio', 3, 2)->default(0);
            $table->string('cuenta_bancaria')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
        Schema::create('usuarios', function (Blueprint $table) {
            $table->id('id_usuario');
            $table->string('nombre');
            $table->string('email')->unique();
            $table->string('password_hash');
            $table->string('telefono')->nullable();
            $table->foreignId('rol_id')->constrained('roles', 'id_rol');
            $table->foreignId('comunidad_id')->nullable()->constrained('comunidades', 'id_comunidad')->nullOnDelete();
            $table->foreignId('proveedor_id')->nullable()->constrained('proveedores', 'id_proveedor')->nullOnDelete();
            $table->boolean('activo')->default(true);
            $table->rememberToken();
            $table->timestamps();
        });
        Schema::create('incidencias', function (Blueprint $table) {
            $table->id('id_incidencia');
            $table->string('titulo');
            $table->text('descripcion');
            $table->timestamp('fecha_creacion')->useCurrent();
            $table->timestamp('fecha_asignacion')->nullable();
            $table->timestamp('fecha_resolucion')->nullable();
            $table->enum('prioridad', ['baja', 'media', 'alta', 'urgente'])->default('media');
            $table->string('estado_actual')->default('pendiente');
            $table->decimal('monto_presupuesto', 14, 2)->nullable();
            $table->foreignId('comunidad_id')->constrained('comunidades', 'id_comunidad');
            $table->foreignId('vecino_id')->constrained('usuarios', 'id_usuario');
            $table->foreignId('proveedor_id')->nullable()->constrained('proveedores', 'id_proveedor')->nullOnDelete();
            $table->timestamps();
            $table->index(['comunidad_id', 'estado_actual', 'prioridad']);
        });
        Schema::create('pagos', function (Blueprint $table) {
            $table->id('id_pago');
            $table->string('id_deuda_adams')->unique();
            $table->string('doc_id')->unique();
            $table->decimal('monto', 14, 2);
            $table->string('moneda', 3)->default('PYG');
            $table->enum('estado_pago', ['pendiente', 'pagado', 'cancelado', 'expirado'])->default('pendiente');
            $table->timestamp('fecha_creacion')->useCurrent();
            $table->timestamp('fecha_pago')->nullable();
            $table->text('url_pago_adams')->nullable();
            $table->json('respuesta_webhook_json')->nullable();
            $table->foreignId('incidencia_id')->nullable()->constrained('incidencias', 'id_incidencia')->nullOnDelete();
            $table->foreignId('usuario_id')->constrained('usuarios', 'id_usuario');
            $table->foreignId('comunidad_id')->constrained('comunidades', 'id_comunidad');
            $table->timestamps();
        });
        Schema::create('historial_estados', function (Blueprint $table) {
            $table->id('id_historial');
            $table->string('estado_anterior')->nullable();
            $table->string('estado_nuevo');
            $table->timestamp('fecha_cambio')->useCurrent();
            $table->text('comentario')->nullable();
            $table->foreignId('incidencia_id')->constrained('incidencias', 'id_incidencia')->cascadeOnDelete();
            $table->foreignId('usuario_id')->constrained('usuarios', 'id_usuario');
            $table->timestamps();
        });
        Schema::create('archivos', function (Blueprint $table) {
            $table->id('id_archivo');
            $table->string('nombre_archivo');
            $table->string('ruta');
            $table->string('tipo_archivo');
            $table->timestamp('fecha_subida')->useCurrent();
            $table->foreignId('incidencia_id')->constrained('incidencias', 'id_incidencia')->cascadeOnDelete();
            $table->timestamps();
        });
        Schema::create('notificaciones', function (Blueprint $table) {
            $table->id('id_notificacion');
            $table->string('tipo');
            $table->string('asunto');
            $table->text('mensaje');
            $table->timestamp('fecha_envio')->useCurrent();
            $table->boolean('leida')->default(false);
            $table->foreignId('usuario_id')->constrained('usuarios', 'id_usuario')->cascadeOnDelete();
            $table->timestamps();
        });
        Schema::create('bitacora_auditorias', function (Blueprint $table) {
            $table->id('id_bitacora');
            $table->foreignId('usuario_id')->nullable()->constrained('usuarios', 'id_usuario')->nullOnDelete();
            $table->string('accion');
            $table->string('entidad');
            $table->unsignedBigInteger('entidad_id')->nullable();
            $table->json('datos_anteriores')->nullable();
            $table->json('datos_nuevos')->nullable();
            $table->string('ip')->nullable();
            $table->string('user_agent')->nullable();
            $table->timestamps();
            $table->index(['entidad', 'entidad_id']);
        });
        Schema::create('sesiones', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->foreignId('usuario_id')->nullable()->index()->constrained('usuarios', 'id_usuario')->nullOnDelete();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });
        Schema::create('usuario_historiales', function (Blueprint $table) {
            $table->id();
            $table->foreignId('usuario_id')->constrained('usuarios', 'id_usuario')->cascadeOnDelete();
            $table->string('evento');
            $table->json('datos')->nullable();
            $table->timestamp('fecha')->useCurrent();
        });
        Schema::create('personal_access_tokens', function (Blueprint $table) {
            $table->id();
            $table->morphs('tokenable');
            $table->text('name');
            $table->string('token', 64)->unique();
            $table->text('abilities')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['personal_access_tokens','usuario_historiales','sesiones','bitacora_auditorias','notificaciones','archivos','historial_estados','pagos','incidencias','usuarios','proveedores','comunidades','rol_permiso','permisos','roles'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
