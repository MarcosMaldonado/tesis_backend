<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class MovimientoSuscripcion extends Model {
    protected $table='movimientos_suscripcion';protected $guarded=['id'];protected $hidden=['huella_solicitud','solicitud_id'];protected $casts=['detalle'=>'array'];
    public function actor(){return $this->belongsTo(User::class,'actor_id','id_usuario')->withTrashed();}
}
