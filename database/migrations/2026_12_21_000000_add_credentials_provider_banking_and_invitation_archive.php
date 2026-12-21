<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\{DB, Crypt};

return new class extends Migration {
    public function up(): void
    {
        Schema::table('usuarios', function (Blueprint $t) {
            $t->boolean('debe_cambiar_password')->default(false);
            $t->uuid('credencial_version')->nullable();
        });
        Schema::table('proveedores', fn (Blueprint $t) => $t->text('datos_bancarios')->nullable());
        Schema::table('invitaciones', fn (Blueprint $t) => $t->softDeletes());
        DB::table('proveedores')->whereNotNull('cuenta_bancaria')->orderBy('id_proveedor')->chunkById(100,function ($providers) {
            foreach ($providers as $provider) DB::table('proveedores')->where('id_proveedor',$provider->id_proveedor)->update([
                'datos_bancarios'=>Crypt::encryptString(json_encode(['numero_cuenta'=>$provider->cuenta_bancaria])), 'cuenta_bancaria'=>null,
            ]);
        },'id_proveedor');
    }

    public function down(): void
    {
        Schema::table('invitaciones', fn (Blueprint $t) => $t->dropSoftDeletes());
        Schema::table('proveedores', fn (Blueprint $t) => $t->dropColumn('datos_bancarios'));
        Schema::table('usuarios', fn (Blueprint $t) => $t->dropColumn(['debe_cambiar_password','credencial_version']));
    }
};
