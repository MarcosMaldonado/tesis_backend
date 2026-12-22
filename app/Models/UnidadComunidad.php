<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class UnidadComunidad extends Model {
    protected $table='unidades_comunidad';protected $fillable=['comunidad_id','codigo','activa'];protected $casts=['activa'=>'boolean'];
}
