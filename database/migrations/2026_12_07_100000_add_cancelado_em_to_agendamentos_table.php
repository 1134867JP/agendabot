<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Momento em que o agendamento foi cancelado. Sem ele não dá para separar
     * cancelamento com antecedência de cancelamento em cima da hora, nem saber
     * se o horário foi ocupado de novo depois. Cancelamentos anteriores a esta
     * coluna ficam com NULL e entram nas métricas como "sem registro".
     */
    public function up(): void
    {
        Schema::table('agendamentos', function (Blueprint $table): void {
            $table->timestampTz('cancelado_em')->nullable()->after('status');
        });
    }

    public function down(): void
    {
        Schema::table('agendamentos', function (Blueprint $table): void {
            $table->dropColumn('cancelado_em');
        });
    }
};
