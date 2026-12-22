<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class Comunidad extends Model {
    protected $table='comunidades';
    protected $primaryKey='id_comunidad';
    protected $fillable=['nombre','direccion','ciudad','telefono','email_admin','adams_merchant_id','adams_api_key','activa'];
    protected $hidden=['adams_api_key'];
    protected $casts=['adams_api_key'=>'encrypted','activa'=>'boolean'];
    public function usuarios(){return $this->hasMany(User::class,'comunidad_id','id_comunidad');}
    public function incidencias(){return $this->hasMany(Incidencia::class,'comunidad_id','id_comunidad');}
    public function suscripcionSaas(){return $this->hasOne(Suscripcion::class,'gestion_comunidad_id','id_comunidad');}
}
