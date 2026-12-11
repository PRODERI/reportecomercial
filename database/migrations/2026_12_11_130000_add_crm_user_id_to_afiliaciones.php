<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('afiliaciones', function (Blueprint $table) {
            // Vendedor del CRM al que se asignó el lead; sirve para repartir por turnos.
            $table->unsignedInteger('crm_user_id')->nullable()->after('crm_lead_at')->index();
        });
    }

    public function down(): void
    {
        Schema::table('afiliaciones', function (Blueprint $table) {
            $table->dropIndex(['crm_user_id']);
            $table->dropColumn('crm_user_id');
        });
    }
};
