<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Cada CRM (Acoficum, Proderi) tiene sus propias metas mensuales. Las
     * filas existentes quedan como `crm_acoficum`.
     */
    public function up(): void
    {
        Schema::table('sales_goals', function (Blueprint $table) {
            $table->string('source')->default('crm_acoficum')->after('id');
            $table->dropUnique(['year', 'month']);
            $table->unique(['source', 'year', 'month']);
        });
    }

    public function down(): void
    {
        Schema::table('sales_goals', function (Blueprint $table) {
            $table->dropUnique(['source', 'year', 'month']);
            $table->unique(['year', 'month']);
            $table->dropColumn('source');
        });
    }
};
