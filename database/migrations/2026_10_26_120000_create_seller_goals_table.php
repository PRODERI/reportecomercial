<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('seller_goals', function (Blueprint $table) {
            $table->id();
            // Cada CRM (Acoficum, Proderi) tiene sus propios vendedores y metas.
            $table->string('source')->default('crm_acoficum');
            // Id del propietario en el CRM (Krayin), no un usuario de esta app:
            // los vendedores viven en el CRM y no tienen cuenta aquí.
            $table->string('vendedor_id');
            $table->unsignedTinyInteger('month'); // 1-12
            $table->unsignedSmallInteger('year');
            $table->decimal('target_amount', 14, 2);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['source', 'vendedor_id', 'year', 'month']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('seller_goals');
    }
};
