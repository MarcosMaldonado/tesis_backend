<?php
namespace App\Services;
use App\Models\BitacoraAuditoria;
use Illuminate\Http\Request;
class AuditService { public function record(Request $request,string $accion,string $entidad,?int $id=null,mixed $antes=null,mixed $despues=null): void { BitacoraAuditoria::create(['usuario_id'=>$request->user()?->id_usuario,'accion'=>$accion,'entidad'=>$entidad,'entidad_id'=>$id,'datos_anteriores'=>$antes,'datos_nuevos'=>$despues,'ip'=>$request->ip(),'user_agent'=>substr((string)$request->userAgent(),0,255)]); } }
