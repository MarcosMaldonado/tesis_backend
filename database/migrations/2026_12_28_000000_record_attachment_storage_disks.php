<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Schema};

return new class extends Migration {
    public function up(): void
    {
        $legacyDisk=config('filesystems.default','local');
        foreach (['archivos','comprobantes_pago'] as $name) {
            Schema::table($name,fn(Blueprint $table)=>$table->string('disco',40)->nullable());
            DB::table($name)->whereNull('disco')->update(['disco'=>$legacyDisk]);
        }
    }
    public function down(): void
    {
        foreach (['archivos','comprobantes_pago'] as $name) Schema::table($name,fn(Blueprint $table)=>$table->dropColumn('disco'));
    }
};
