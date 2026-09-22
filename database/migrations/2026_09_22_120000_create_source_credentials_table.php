<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Credenciales de las fuentes de datos editables desde la UI
 * (/configuracion/credenciales), para no tener que entrar por SSH a cambiar
 * un token cada vez que caduca — y, sobre todo, para que el cambio aplique
 * sin `config:cache` ni reinicio de los workers de la cola.
 *
 * `key` es literalmente la clave bajo `services.*` de config/services.php
 * (ej. `crm_acoficum.token`), para que `App\Support\SourceCredentials`
 * pueda caer a `.env` sin mantener una tabla de equivalencias aparte.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('source_credentials', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            // Cifrado en reposo vía el cast 'encrypted' del modelo: la fila
            // guarda texto cifrado con APP_KEY, nunca el token en claro.
            $table->text('value')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('source_credentials');
    }
};
