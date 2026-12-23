<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class BitacoraAuditoria extends Model { protected $table='bitacora_auditorias'; protected $primaryKey='id_bitacora'; protected $fillable=['usuario_id','comunidad_id','accion','entidad','entidad_id','datos_anteriores','datos_nuevos','ip','user_agent']; protected $casts=['datos_anteriores'=>'array','datos_nuevos'=>'array']; public function usuario(){return $this->belongsTo(User::class,'usuario_id','id_usuario')->withTrashed();} }
