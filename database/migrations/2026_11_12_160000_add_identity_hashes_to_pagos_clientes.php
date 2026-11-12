<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pagos_clientes', function (Blueprint $table) {
            $table->string('email_hash', 64)->nullable()->index();
            $table->string('telefono_hash', 64)->nullable()->index();
            $table->string('documento_hash', 64)->nullable()->index();
            $table->string('nit_hash', 64)->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('pagos_clientes', function (Blueprint $table) {
            $table->dropColumn(['email_hash', 'telefono_hash', 'documento_hash', 'nit_hash']);
        });
    }
};
