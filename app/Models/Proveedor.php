<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Proveedor extends Model
{
    use SoftDeletes;
    protected $table = 'proveedores';
    protected $primaryKey = 'id_proveedor';
    protected $fillable = ['nombre_completo','nif_ruc','direccion','telefono','email','especialidad','calificacion_promedio','datos_bancarios'];
    protected $hidden = ['cuenta_bancaria','datos_bancarios'];
    protected $casts = ['datos_bancarios'=>'encrypted:array'];
    public function incidencias() { return $this->hasMany(Incidencia::class,'proveedor_id','id_proveedor'); }
}
