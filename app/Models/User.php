<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable;

    protected $table = 'usuarios';
    protected $primaryKey = 'id_usuario';
    protected $fillable = ['nombre','email','password_hash','telefono','rol_id','comunidad_id','proveedor_id','activo'];
    protected $hidden = ['password_hash','remember_token'];
    protected $casts = ['password_hash' => 'hashed', 'activo' => 'boolean'];

    public function getAuthPassword(): string { return $this->password_hash; }
    public function role() { return $this->belongsTo(Role::class, 'rol_id', 'id_rol'); }
    public function comunidad() { return $this->belongsTo(Comunidad::class, 'comunidad_id', 'id_comunidad'); }
    public function proveedor() { return $this->belongsTo(Proveedor::class, 'proveedor_id', 'id_proveedor'); }
    public function incidencias() { return $this->hasMany(Incidencia::class, 'vecino_id', 'id_usuario'); }
}
