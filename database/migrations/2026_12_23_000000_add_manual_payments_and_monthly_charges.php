<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Schema};

return new class extends Migration {
    public function up(): void
    {
        Schema::table('pagos',function (Blueprint $t) {
            $t->string('tipo',20)->default('presupuesto')->index();
            $t->string('origen',20)->default('pasarela');
            $t->string('concepto',180)->nullable();
            $t->boolean('pago_por_vecino')->default(false);
            $t->date('periodo')->nullable()->index();
            $t->date('vencimiento')->nullable();
            $t->string('departamento',80)->nullable();
            $t->string('clave_periodica',100)->nullable()->unique();
            $t->foreignId('creador_id')->nullable()->constrained('usuarios','id_usuario');
            $t->foreignId('verificado_por_id')->nullable()->constrained('usuarios','id_usuario');
            $t->timestamp('verificado_en')->nullable();
            $t->string('motivo_cancelacion',1000)->nullable();
        });
        DB::table('pagos')->whereIn('usuario_id',DB::table('usuarios')->whereIn('rol_id',DB::table('roles')->where('nombre','vecino')->select('id_rol'))->select('id_usuario'))
            ->update(['pago_por_vecino'=>true]);
        Schema::create('comprobantes_pago',function (Blueprint $t) {
            $t->id();$t->foreignId('pago_id')->constrained('pagos','id_pago');
            $t->foreignId('registrado_por_id')->constrained('usuarios','id_usuario');
            $t->uuid('solicitud_id')->unique();
            $t->date('fecha_declarada');$t->string('metodo',30);$t->string('referencia',120)->nullable();
            $t->string('observacion',1000)->nullable();
            $t->string('nombre_archivo');$t->string('ruta');$t->string('mime',80);$t->string('archivo_sha256',64);
            $t->string('estado_revision',20)->default('pendiente');
            $t->foreignId('revisor_id')->nullable()->constrained('usuarios','id_usuario');
            $t->timestamp('revisado_en')->nullable();$t->string('motivo_revision',1000)->nullable();$t->timestamps();
        });
        $this->preserveSqliteGuards();
    }
    public function down(): void
    {
        Schema::dropIfExists('comprobantes_pago');
        Schema::table('pagos',function (Blueprint $t) {
            $t->dropConstrainedForeignId('creador_id');$t->dropConstrainedForeignId('verificado_por_id');
            $t->dropColumn(['tipo','origen','concepto','pago_por_vecino','periodo','vencimiento','departamento','clave_periodica','verificado_en','motivo_cancelacion']);
        });
        $this->preserveSqliteGuards();
    }

    private function preserveSqliteGuards(): void
    {
        // SQLite rebuilds a table when adding/removing foreign keys; restore its existing domain guards.
        if (DB::connection()->getDriverName()!=='sqlite') return;
        foreach (['INSERT','UPDATE'] as $operation) DB::unprepared('CREATE TRIGGER IF NOT EXISTS pago_monto_'.strtolower($operation)
            ." BEFORE {$operation} ON pagos WHEN NOT (NEW.monto >= 1) BEGIN SELECT RAISE(ABORT, 'pago_monto'); END");
    }
};
