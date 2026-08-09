<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class Notificacion extends Model { protected $table='notificaciones'; protected $primaryKey='id_notificacion'; protected $fillable=['tipo','asunto','mensaje','fecha_envio','leida','usuario_id']; protected $casts=['leida'=>'boolean','fecha_envio'=>'datetime']; }
