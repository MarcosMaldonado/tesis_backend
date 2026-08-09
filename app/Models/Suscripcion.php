<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class Suscripcion extends Model { protected $table='suscripciones'; protected $primaryKey='id_suscripcion'; protected $fillable=['comunidad_id','plan_id','fecha_inicio','fecha_fin','estado']; protected $casts=['fecha_inicio'=>'date','fecha_fin'=>'date']; public function plan(){return $this->belongsTo(Plan::class,'plan_id','id_plan');} public function comunidad(){return $this->belongsTo(Comunidad::class,'comunidad_id','id_comunidad');} }
