<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class HistorialEstado extends Model { protected $table='historial_estados'; protected $primaryKey='id_historial'; protected $fillable=['estado_anterior','estado_nuevo','fecha_cambio','comentario','incidencia_id','usuario_id']; protected $casts=['fecha_cambio'=>'datetime']; }
