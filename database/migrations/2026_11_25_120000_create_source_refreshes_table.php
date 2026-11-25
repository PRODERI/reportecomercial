<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Seguimiento de cada actualización de fuente (una fila por fuente y por
 * refresh, manual o programado). Alimenta el aviso no bloqueante de
 * "Actualizando datos…" y la pantalla Administración → Cola de
 * actualización. Ver App\Models\SourceRefresh.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('source_refreshes', function (Blueprint $table) {
            $table->id();
            $table->string('source');
            $table->string('origen'); // manual | programado
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status'); // pendiente | en_proceso | ok | error
            $table->text('error_message')->nullable();
            $table->timestamp('queued_at');
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'queued_at']);
            $table->index('queued_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('source_refreshes');
    }
};
