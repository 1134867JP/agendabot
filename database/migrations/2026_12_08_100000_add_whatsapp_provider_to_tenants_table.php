<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Provedor de WhatsApp escolhido por tenant: 'evolution' (padrão) ou 'meta_cloud'. */
    public function up(): void
    {
        Schema::table('tenants', function (Blueprint $table): void {
            $table->string('whatsapp_provider', 20)->default('evolution');
        });
    }

    public function down(): void
    {
        Schema::table('tenants', function (Blueprint $table): void {
            $table->dropColumn('whatsapp_provider');
        });
    }
};
