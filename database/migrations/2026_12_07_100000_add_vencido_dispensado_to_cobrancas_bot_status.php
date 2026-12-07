<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement('ALTER TABLE cobrancas_bot DROP CONSTRAINT IF EXISTS cobrancas_bot_status_check');
        DB::statement("ALTER TABLE cobrancas_bot ADD CONSTRAINT cobrancas_bot_status_check CHECK (status IN ('pendente', 'pago', 'vencido', 'falhou', 'isento', 'dispensado'))");
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::table('cobrancas_bot')->where('status', 'vencido')->update(['status' => 'pendente']);
        DB::table('cobrancas_bot')->where('status', 'dispensado')->update(['status' => 'isento']);
        DB::statement('ALTER TABLE cobrancas_bot DROP CONSTRAINT IF EXISTS cobrancas_bot_status_check');
        DB::statement("ALTER TABLE cobrancas_bot ADD CONSTRAINT cobrancas_bot_status_check CHECK (status IN ('pendente', 'pago', 'falhou', 'isento'))");
    }
};
