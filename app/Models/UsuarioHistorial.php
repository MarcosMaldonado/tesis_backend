<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class UsuarioHistorial extends Model { protected $table='usuario_historiales'; public $timestamps=false; protected $fillable=['usuario_id','evento','datos','fecha']; protected $casts=['datos'=>'array','fecha'=>'datetime']; }
