<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('usuarios',fn(Blueprint $table)=>$table->foreignId('unidad_id')->nullable()->constrained('unidades_comunidad'));
        Schema::table('invitaciones',fn(Blueprint $table)=>$table->foreignId('unidad_id')->nullable()->constrained('unidades_comunidad'));
    }
    public function down(): void
    {
        Schema::table('invitaciones',fn(Blueprint $table)=>$table->dropConstrainedForeignId('unidad_id'));
        Schema::table('usuarios',fn(Blueprint $table)=>$table->dropConstrainedForeignId('unidad_id'));
    }
};
