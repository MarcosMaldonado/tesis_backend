<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $this->renameDomain('incidenclic.test', 'gestionincidencias.test');
    }

    public function down(): void
    {
        $this->renameDomain('gestionincidencias.test', 'incidenclic.test');
    }

    private function renameDomain(string $from, string $to): void
    {
        DB::table('usuarios')
            ->where('email', 'like', "%@{$from}")
            ->update(['email' => DB::raw("REPLACE(email, '@{$from}', '@{$to}')")]);

        DB::table('comunidades')
            ->where('email_admin', 'like', "%@{$from}")
            ->update(['email_admin' => DB::raw("REPLACE(email_admin, '@{$from}', '@{$to}')")]);

        DB::table('proveedores')
            ->where('email', 'like', "%@{$from}")
            ->update(['email' => DB::raw("REPLACE(email, '@{$from}', '@{$to}')")]);
    }
};
