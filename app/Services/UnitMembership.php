<?php

namespace App\Services;

use App\Models\{UnidadComunidad,User};
use Illuminate\Validation\ValidationException;

class UnitMembership
{
    // Called inside the transaction after locking the target community.
    // Legacy text remains untouched until an administrator selects a catalog unit.
    public static function apply(array $data,?User $current=null): array
    {
        $communityChanged=$current && (int)$current->comunidad_id!==(int)$data['comunidad_id'];
        if(!array_key_exists('unidad_id',$data)) {
            if($communityChanged)return [...$data,'unidad_id'=>null,'departamento'=>null];
            if(!$current?->unidad_id)return $data;
            $data['unidad_id']=$current->unidad_id;
        }
        if(!$data['unidad_id']) {
            if($current?->unidad_id && !array_key_exists('departamento',$data))$data['departamento']=null;
            return $data;
        }
        $unit=UnidadComunidad::whereKey($data['unidad_id'])->lockForUpdate()->first();
        $retaining=$current && !$communityChanged && (int)$current->unidad_id===(int)$data['unidad_id'];
        if(!$unit || (int)$unit->comunidad_id!==(int)$data['comunidad_id'] || (!$unit->activa && !$retaining)) {
            throw ValidationException::withMessages(['unidad_id'=>'Seleccioná una unidad activa del edificio indicado.']);
        }
        return [...$data,'unidad_id'=>$unit->id,'departamento'=>$unit->codigo];
    }
}
