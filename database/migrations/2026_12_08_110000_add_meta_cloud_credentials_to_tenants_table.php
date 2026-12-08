<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Credenciais da WhatsApp Cloud API (Meta) por tenant. O access_token é
     * guardado criptografado (cast `encrypted`, por isso `text`).
     */
    public function up(): void
    {
        Schema::table('tenants', function (Blueprint $table): void {
            $table->string('meta_waba_id', 40)->nullable();
            $table->string('meta_phone_number_id', 40)->nullable()->index();
            $table->text('meta_access_token')->nullable();
            $table->string('meta_display_phone', 30)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('tenants', function (Blueprint $table): void {
            $table->dropIndex(['meta_phone_number_id']);
            $table->dropColumn(['meta_waba_id', 'meta_phone_number_id', 'meta_access_token', 'meta_display_phone']);
        });
    }
};
