<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class Plan extends Model { protected $table='planes'; protected $primaryKey='id_plan'; protected $fillable=['nombre','descripcion','precio_mensual','limite_comunidades','limite_usuarios','activo']; protected $casts=['precio_mensual'=>'decimal:2','activo'=>'boolean','catalogo_fijo'=>'boolean','limite_unidades'=>'integer','unidades_desde'=>'integer']; public function suscripciones(){return $this->hasMany(Suscripcion::class,'plan_id','id_plan');} }
