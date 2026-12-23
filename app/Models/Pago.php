<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class Pago extends Model {
    protected $table='pagos'; protected $primaryKey='id_pago';
    protected $fillable=['id_deuda_adams','doc_id','monto','moneda','estado_pago','fecha_creacion','fecha_pago','url_pago_adams','respuesta_webhook_json','incidencia_id','usuario_id','comunidad_id',
        'tipo','origen','concepto','pago_por_vecino','periodo','vencimiento','departamento','clave_periodica','creador_id','verificado_por_id','verificado_en','motivo_cancelacion'];
    protected $hidden=['respuesta_webhook_json','clave_periodica'];
    protected $casts=['respuesta_webhook_json'=>'array','fecha_creacion'=>'datetime','fecha_pago'=>'datetime','monto'=>'decimal:2','pago_por_vecino'=>'boolean','periodo'=>'date','vencimiento'=>'date','verificado_en'=>'datetime'];
    public function incidencia(){return $this->belongsTo(Incidencia::class,'incidencia_id','id_incidencia');}
    public function usuario(){return $this->belongsTo(User::class,'usuario_id','id_usuario')->withTrashed();}
    public function comunidad(){return $this->belongsTo(Comunidad::class,'comunidad_id','id_comunidad');}
    public function comprobantes(){return $this->hasMany(ComprobantePago::class,'pago_id','id_pago')->orderByDesc('id');}
    public function verificador(){return $this->belongsTo(User::class,'verificado_por_id','id_usuario')->withTrashed();}
}
