<?php
namespace Database\Seeders;
use App\Models\{Comunidad,HistorialEstado,Incidencia,Pago,Plan,Proveedor,Role,Suscripcion,User};
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
class DatabaseSeeder extends Seeder {
 public function run(): void {
  $plan=Plan::firstOrCreate(['nombre'=>'Comunidad'],['descripcion'=>'Plan inicial para una comunidad residencial','precio_mensual'=>149000,'limite_comunidades'=>1,'limite_usuarios'=>150,'activo'=>true]);
  if (Role::query()->exists()) return;
  $super=Role::create(['nombre'=>'superadministrador','descripcion'=>'Control global SaaS']);$admin=Role::create(['nombre'=>'administrador','descripcion'=>'Gestión de comunidad']);$vecino=Role::create(['nombre'=>'vecino','descripcion'=>'Residente']);$providerRole=Role::create(['nombre'=>'proveedor','descripcion'=>'Proveedor de servicios']);
  $c=Comunidad::create(['nombre'=>'Edificio Arasy','direccion'=>'Av. España 1845','ciudad'=>'Asunción','telefono'=>'021 555 0101','email_admin'=>'admin@gestionincidencias.test']);
  Suscripcion::create(['comunidad_id'=>$c->id_comunidad,'plan_id'=>$plan->id_plan,'fecha_inicio'=>now()->toDateString(),'estado'=>'prueba']);
  $p1=Proveedor::create(['nombre_completo'=>'ElectroSur Servicios','nif_ruc'=>'80012345-6','direccion'=>'Asunción','telefono'=>'0981 222333','email'=>'electro@gestionincidencias.test','especialidad'=>'Electricidad','calificacion_promedio'=>4.8]);
  $p2=Proveedor::create(['nombre_completo'=>'HidroFix Paraguay','nif_ruc'=>'80098765-4','direccion'=>'Fernando de la Mora','telefono'=>'0971 444555','email'=>'hidro@gestionincidencias.test','especialidad'=>'Plomería','calificacion_promedio'=>4.6]);
  $users=[
   'super'=>User::create(['nombre'=>'Super Administración','email'=>'super@gestionincidencias.test','password_hash'=>Hash::make('Demo2026!'),'rol_id'=>$super->id_rol,'activo'=>true]),
   'admin'=>User::create(['nombre'=>'Ana Administradora','email'=>'admin@gestionincidencias.test','password_hash'=>Hash::make('Demo2026!'),'telefono'=>'0981 100200','rol_id'=>$admin->id_rol,'comunidad_id'=>$c->id_comunidad,'activo'=>true]),
   'vecino'=>User::create(['nombre'=>'Carlos Vecino','email'=>'vecino@gestionincidencias.test','password_hash'=>Hash::make('Demo2026!'),'telefono'=>'0981 300400','rol_id'=>$vecino->id_rol,'comunidad_id'=>$c->id_comunidad,'activo'=>true]),
   'proveedor'=>User::create(['nombre'=>'José Técnico','email'=>'proveedor@gestionincidencias.test','password_hash'=>Hash::make('Demo2026!'),'telefono'=>'0981 222333','rol_id'=>$providerRole->id_rol,'comunidad_id'=>$c->id_comunidad,'proveedor_id'=>$p1->id_proveedor,'activo'=>true]),
  ];
  $samples=[['Ascensor detenido en el piso 5','El ascensor principal emite una alarma y no abre la puerta.','urgente','en_proceso',$p1,1250000],['Filtración en estacionamiento','Se observa agua cerca de la columna B12.','alta','asignado',$p2,680000],['Luz del acceso peatonal','La luminaria de entrada dejó de funcionar.','media','resuelto',$p1,240000],['Portón con ruido al cerrar','Requiere inspección preventiva del motor.','baja','pendiente',null,null]];
  foreach($samples as $i=>$s){$inc=Incidencia::create(['titulo'=>$s[0],'descripcion'=>$s[1],'prioridad'=>$s[2],'estado_actual'=>$s[3],'monto_presupuesto'=>$s[5],'comunidad_id'=>$c->id_comunidad,'vecino_id'=>$users['vecino']->id_usuario,'proveedor_id'=>$s[4]?->id_proveedor,'fecha_asignacion'=>$s[4]?now()->subDays(2):null,'fecha_resolucion'=>$s[3]==='resuelto'?now()->subHours(8):null,'fecha_creacion'=>now()->subDays($i+1)]);HistorialEstado::create(['estado_nuevo'=>$s[3],'comentario'=>'Dato de demostración','incidencia_id'=>$inc->id_incidencia,'usuario_id'=>$users['admin']->id_usuario]);if($s[5])Pago::create(['id_deuda_adams'=>'DEMO-DEBT-'.$inc->id_incidencia,'doc_id'=>'DEMO-DOC-'.$inc->id_incidencia,'monto'=>$s[5],'estado_pago'=>$i===2?'pagado':'pendiente','fecha_pago'=>$i===2?now()->subHours(7):null,'url_pago_adams'=>'http://localhost:5173/pagos/demo/DEMO-DEBT-'.$inc->id_incidencia,'incidencia_id'=>$inc->id_incidencia,'usuario_id'=>$users['vecino']->id_usuario,'comunidad_id'=>$c->id_comunidad]);}
 }
}
