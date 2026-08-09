<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class Sesion extends Model { protected $table='sesiones'; protected $keyType='string'; public $incrementing=false; public $timestamps=false; protected $guarded=[]; }
