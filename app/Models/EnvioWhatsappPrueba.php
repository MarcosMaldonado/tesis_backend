<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EnvioWhatsappPrueba extends Model
{
    protected $table = 'envios_whatsapp_prueba';
    protected $guarded = ['id'];
    protected $hidden = ['destinatario','clave_evento'];
    protected $casts = ['destinatario'=>'encrypted','solicitado_en'=>'datetime','consultado_en'=>'datetime'];
}
