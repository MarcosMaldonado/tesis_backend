<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration { public function up():void {Schema::table('sesiones',fn(Blueprint $t)=>$t->renameColumn('usuario_id','user_id'));} public function down():void {Schema::table('sesiones',fn(Blueprint $t)=>$t->renameColumn('user_id','usuario_id'));} };
