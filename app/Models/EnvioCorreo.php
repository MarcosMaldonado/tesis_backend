<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EnvioCorreo extends Model
{
    protected $table = 'envios_correo';
    protected $guarded = ['id'];
    protected $hidden = ['contenido'];
    protected $casts = ['contenido' => 'encrypted:array', 'enviado_en' => 'datetime'];
    public function invitacion() { return $this->belongsTo(Invitacion::class, 'invitacion_id', 'id_invitacion'); }
}
