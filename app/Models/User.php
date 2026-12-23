<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable, SoftDeletes;

    protected $table = 'usuarios';
    protected $primaryKey = 'id_usuario';
    protected $attributes = ['activo' => true];
    protected $fillable = ['nombre','email','password_hash','telefono','rol_id','comunidad_id','proveedor_id','activo','departamento','unidad_id','debe_cambiar_password','credencial_version','email_verified_at'];
    protected $hidden = ['password_hash','remember_token','credencial_version'];
    protected $casts = ['password_hash' => 'hashed', 'activo' => 'boolean', 'debe_cambiar_password' => 'boolean','email_verified_at'=>'datetime'];

    public function getAuthPassword(): string { return $this->password_hash; }
    public function role() { return $this->belongsTo(Role::class, 'rol_id', 'id_rol'); }
    public function comunidad() { return $this->belongsTo(Comunidad::class, 'comunidad_id', 'id_comunidad'); }
    public function proveedor() { return $this->belongsTo(Proveedor::class, 'proveedor_id', 'id_proveedor'); }
    public function unidad() { return $this->belongsTo(UnidadComunidad::class,'unidad_id'); }
    public function incidencias() { return $this->hasMany(Incidencia::class, 'vecino_id', 'id_usuario'); }
}
