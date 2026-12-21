<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private function guards(): array
    {
        return [
            ['incidencias','inc_estado',"estado_actual IN ('pendiente','asignado','en_proceso','requiere_repuesto','resuelto','cerrado')"],
            ['incidencias','inc_monto','monto_presupuesto IS NULL OR monto_presupuesto >= 0'],
            ['incidencias','inc_fechas','fecha_resolucion IS NULL OR fecha_resolucion >= fecha_creacion'],
            ['pagos','pago_monto','monto >= 1'],
            ['planes','plan_limites','precio_mensual >= 0 AND limite_usuarios >= 1 AND limite_comunidades >= 1'],
            ['suscripciones','sus_fechas','fecha_fin IS NULL OR fecha_fin >= fecha_inicio'],
        ];
    }

    public function up(): void
    {
        // Validate existing data before any DDL (MySQL DDL is not transactional).
        foreach ($this->guards() as [$table,$name,$condition]) {
            if (DB::table($table)->whereRaw('NOT ('.$condition.')')->exists()) {
                throw new RuntimeException('Hay datos incompatibles con '.$name.'. Revisar antes de aplicar las restricciones.');
            }
        }
        foreach ($this->guards() as [$table,$name,$condition]) {
            if (DB::connection()->getDriverName() === 'sqlite') {
                $new = preg_replace('/\b(estado_actual|monto_presupuesto|fecha_asignacion|fecha_creacion|fecha_resolucion|monto|precio_mensual|limite_usuarios|limite_comunidades|fecha_fin|fecha_inicio)\b/','NEW.$1',$condition);
                foreach (['INSERT','UPDATE'] as $operation) {
                    $trigger = $name.'_'.strtolower($operation);
                    DB::unprepared("CREATE TRIGGER {$trigger} BEFORE {$operation} ON {$table} WHEN NOT ({$new}) BEGIN SELECT RAISE(ABORT, '{$name}'); END");
                }
            } else {
                DB::statement("ALTER TABLE {$table} ADD CONSTRAINT {$name} CHECK ({$condition})");
            }
        }
    }

    public function down(): void
    {
        foreach ($this->guards() as [$table,$name]) {
            if (DB::connection()->getDriverName() === 'sqlite') {
                DB::unprepared("DROP TRIGGER IF EXISTS {$name}_insert");
                DB::unprepared("DROP TRIGGER IF EXISTS {$name}_update");
            } else {
                $syntax = DB::connection()->getDriverName() === 'mysql' ? 'CHECK' : 'CONSTRAINT';
                DB::statement("ALTER TABLE {$table} DROP {$syntax} {$name}");
            }
        }
    }
};
