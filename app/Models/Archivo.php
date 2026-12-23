<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class Archivo extends Model { protected $table='archivos'; protected $primaryKey='id_archivo'; protected $fillable=['nombre_archivo','ruta','disco','tipo_archivo','fecha_subida','incidencia_id']; protected $casts=['fecha_subida'=>'datetime']; }
