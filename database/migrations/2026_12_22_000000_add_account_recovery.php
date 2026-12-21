<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('password_reset_tokens',function (Blueprint $t) {
            $t->string('email')->primary();$t->string('token');$t->timestamp('created_at')->nullable()->index();
        });
        Schema::table('usuarios',fn (Blueprint $t)=>$t->timestamp('email_verified_at')->nullable());
    }
    public function down(): void
    {
        Schema::table('usuarios',fn (Blueprint $t)=>$t->dropColumn('email_verified_at'));
        Schema::dropIfExists('password_reset_tokens');
    }
};
