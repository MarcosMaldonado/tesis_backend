<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Invitacion extends Model
{
    use SoftDeletes;
    protected $table = 'invitaciones';
    protected $primaryKey = 'id_invitacion';
    protected $guarded = ['id_invitacion'];
    protected $hidden = ['codigo_hash'];
    protected $casts = ['vence_en' => 'datetime', 'usada_en' => 'datetime', 'revocada_en' => 'datetime'];

    public function comunidad() { return $this->belongsTo(Comunidad::class, 'comunidad_id', 'id_comunidad'); }
    public function creador() { return $this->belongsTo(User::class, 'creador_id', 'id_usuario'); }
    public function envios() { return $this->hasMany(EnvioCorreo::class, 'invitacion_id'); }
    public function unidad() { return $this->belongsTo(UnidadComunidad::class,'unidad_id'); }

    public function disponible(): bool
    {
        return !$this->trashed() && !$this->usada_en && !$this->revocada_en && $this->vence_en->isFuture()
            && (!$this->unidad_id || ($this->unidad?->activa && (int)$this->unidad->comunidad_id===(int)$this->comunidad_id))
            && $this->comunidad?->activa && $this->creador?->activo
            && ($this->creador->role?->nombre === 'superadministrador'
                || ($this->creador->role?->nombre === 'administrador'
                    && (int) $this->creador->comunidad_id === (int) $this->comunidad_id));
    }
}
