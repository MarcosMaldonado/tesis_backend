<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class Pago extends Model { protected $table='pagos'; protected $primaryKey='id_pago'; protected $fillable=['id_deuda_adams','doc_id','monto','moneda','estado_pago','fecha_creacion','fecha_pago','url_pago_adams','respuesta_webhook_json','incidencia_id','usuario_id','comunidad_id']; protected $casts=['respuesta_webhook_json'=>'array','fecha_pago'=>'datetime','monto'=>'decimal:2']; public function incidencia(){return $this->belongsTo(Incidencia::class,'incidencia_id','id_incidencia');} }
