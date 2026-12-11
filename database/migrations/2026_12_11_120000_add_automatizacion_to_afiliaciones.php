<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('afiliaciones', function (Blueprint $table) {
            // Marca para no crear dos veces el lead si el trabajo se reintenta.
            $table->string('crm_lead_id', 50)->nullable()->after('envios');
            $table->timestamp('crm_lead_at')->nullable()->after('crm_lead_id');
        });
    }

    public function down(): void
    {
        Schema::table('afiliaciones', function (Blueprint $table) {
            $table->dropColumn(['crm_lead_id', 'crm_lead_at']);
        });
    }
};
