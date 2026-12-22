<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class OrdenSaas extends Model {
    protected $table='ordenes_saas';public $incrementing=false;protected $keyType='string';protected $guarded=[];
    protected $hidden=['solicitud_id','clave_abierta'];
    protected $casts=['monto'=>'decimal:2','precio_usd'=>'decimal:2','tasa_usd_pyg'=>'decimal:4','version_suscripcion'=>'integer',
        'expira_en'=>'datetime','pagado_en'=>'datetime','renovado_en'=>'datetime','vencimiento_anterior'=>'date','vencimiento_nuevo'=>'date'];
}
