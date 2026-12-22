<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Schema};
return new class extends Migration {
    public function up(): void {
        Schema::table('planes', function (Blueprint $t) {
            $t->string('codigo',30)->nullable()->unique();$t->string('moneda',3)->default('PYG');
            $t->unsignedInteger('unidades_desde')->default(1);$t->unsignedInteger('limite_unidades')->nullable();$t->boolean('catalogo_fijo')->default(false);
        });
        foreach ([['basico','Básico',15,1,20],['profesional','Profesional',30,21,50],['empresarial','Empresarial',50,51,null]] as [$code,$name,$price,$from,$limit]) {
            DB::table('planes')->insert(['codigo'=>$code,'nombre'=>DB::table('planes')->where('nombre',$name)->exists() ? $name.' SaaS' : $name,
                'descripcion'=>'Suscripción mensual por comunidad; precio fijo en USD, sin cobro automático.',
                'precio_mensual'=>$price,'moneda'=>'USD','unidades_desde'=>$from,'limite_unidades'=>$limit,'catalogo_fijo'=>true,
                'limite_comunidades'=>1,'limite_usuarios'=>150,'activo'=>true,'created_at'=>now(),'updated_at'=>now()]);
        }
        Schema::table('suscripciones', function (Blueprint $t) {
            $t->unsignedBigInteger('gestion_comunidad_id')->nullable()->unique();
            $t->foreignId('contratado_por_id')->nullable()->constrained('usuarios','id_usuario')->nullOnDelete();
            $t->decimal('precio_acordado',14,2)->nullable();$t->string('moneda',3)->nullable();$t->unsignedInteger('version')->default(1);
        });
        Schema::create('unidades_comunidad',function(Blueprint $t) {
            $t->id();$t->foreignId('comunidad_id')->constrained('comunidades','id_comunidad')->cascadeOnDelete();
            $t->string('codigo',80);$t->boolean('activa')->default(true);$t->timestamps();$t->unique(['comunidad_id','codigo']);
        });
        Schema::create('movimientos_suscripcion',function(Blueprint $t) {
            $t->id();$t->foreignId('suscripcion_id')->constrained('suscripciones','id_suscripcion');
            $t->foreignId('comunidad_id')->constrained('comunidades','id_comunidad');
            $t->foreignId('actor_id')->nullable()->constrained('usuarios','id_usuario')->nullOnDelete();
            $t->uuid('solicitud_id')->unique();$t->string('huella_solicitud',64);$t->string('accion',30);$t->json('detalle');$t->timestamps();
        });
        $this->sqliteGuards();
    }
    private function sqliteGuards(): void {
        if (DB::getDriverName()!=='sqlite') return;
        foreach (['INSERT','UPDATE'] as $operation) {
            $suffix=strtolower($operation);
            DB::unprepared("CREATE TRIGGER IF NOT EXISTS plan_limites_{$suffix} BEFORE {$operation} ON planes WHEN NOT (NEW.precio_mensual >= 0 AND NEW.limite_usuarios >= 1 AND NEW.limite_comunidades >= 1) BEGIN SELECT RAISE(ABORT,'plan_limites'); END");
            DB::unprepared("CREATE TRIGGER IF NOT EXISTS sus_fechas_{$suffix} BEFORE {$operation} ON suscripciones WHEN NOT (NEW.fecha_fin IS NULL OR NEW.fecha_fin >= NEW.fecha_inicio) BEGIN SELECT RAISE(ABORT,'sus_fechas'); END");
        }
    }
    public function down(): void {
        // Never discard a real subscription/history as part of rollback.
        if(DB::table('suscripciones')->whereNotNull('gestion_comunidad_id')->exists())throw new RuntimeException('Hay suscripciones SaaS. Respaldar y resolverlas antes de revertir esta migración.');
        Schema::dropIfExists('movimientos_suscripcion');Schema::dropIfExists('unidades_comunidad');
        Schema::table('suscripciones',function(Blueprint $t) {$t->dropForeign(['contratado_por_id']);$t->dropUnique(['gestion_comunidad_id']);$t->dropColumn(['gestion_comunidad_id','contratado_por_id','precio_acordado','moneda','version']);});
        DB::table('planes')->where('catalogo_fijo',true)->delete();
        Schema::table('planes',function(Blueprint $t) {$t->dropUnique(['codigo']);$t->dropColumn(['codigo','moneda','unidades_desde','limite_unidades','catalogo_fijo']);});$this->sqliteGuards();
    }
};
