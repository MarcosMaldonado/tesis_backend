<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ComprobantePago extends Model
{
    protected $table='comprobantes_pago';
    protected $guarded=['id'];
    protected $hidden=['ruta','archivo_sha256','solicitud_id'];
    protected $casts=['fecha_declarada'=>'date','revisado_en'=>'datetime'];
    public function pago() { return $this->belongsTo(Pago::class,'pago_id','id_pago'); }
    public function registradoPor() { return $this->belongsTo(User::class,'registrado_por_id','id_usuario')->withTrashed(); }
    public function revisor() { return $this->belongsTo(User::class,'revisor_id','id_usuario')->withTrashed(); }
}
