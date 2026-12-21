<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Schema};

return new class extends Migration {
    public function up(): void
    {
        Schema::table('bitacora_auditorias', fn (Blueprint $t) => $t->unsignedBigInteger('comunidad_id')->nullable()->index());
        DB::table('bitacora_auditorias')->orderBy('id_bitacora')->chunkById(100,function ($rows) {
            foreach ($rows as $row) {
                $data = json_decode($row->datos_nuevos ?? $row->datos_anteriores ?? '{}',true) ?: [];
                $community = $data['comunidad_id'] ?? null;
                if (!$community && $row->entidad === 'comunidad') $community = $row->entidad_id;
                if (!$community && $row->entidad === 'pago') $community = DB::table('pagos')->where('id_pago',$row->entidad_id)->value('comunidad_id');
                if (!$community && $row->entidad === 'invitacion') $community = DB::table('invitaciones')->where('id_invitacion',$row->entidad_id)->value('comunidad_id');
                // Unknown historical ownership stays global (superadministrator only).
                if ($community) DB::table('bitacora_auditorias')->where('id_bitacora',$row->id_bitacora)->update(['comunidad_id'=>$community]);
            }
        },'id_bitacora');
    }

    public function down(): void
    {
        Schema::table('bitacora_auditorias', fn (Blueprint $t) => $t->dropColumn('comunidad_id'));
    }
};
