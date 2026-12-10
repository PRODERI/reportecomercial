<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('afiliaciones', function (Blueprint $table) {
            $table->id();
            // Una fila por persona: huella de la cédula, o del correo si no
            // dejó cédula. Único para que nunca entre un duplicado.
            $table->string('persona_key', 64)->unique();
            // Id de la última entrada en Gravity Forms: un reintento del
            // webhook con el mismo id no cuenta como un envío nuevo.
            $table->unsignedBigInteger('gf_entry_id')->nullable()->unique();
            $table->unsignedInteger('gf_form_id')->nullable();
            $table->string('origen', 20); // webhook | importacion

            $table->string('nombres')->nullable();
            $table->string('apellidos')->nullable();
            $table->string('cedula', 50)->nullable()->index();
            $table->string('email')->nullable()->index();
            $table->string('pais')->nullable();
            $table->string('ciudad')->nullable();
            $table->string('direccion')->nullable();
            $table->string('telefono', 50)->nullable();
            $table->string('empresa')->nullable();
            $table->string('cargo')->nullable();
            $table->text('observaciones')->nullable();
            $table->string('hoja_vida_url', 1000)->nullable();
            $table->string('foto_url', 1000)->nullable();

            $table->boolean('autoriza_publicacion')->default(false);
            $table->boolean('acepta_politica_datos')->default(false);
            $table->boolean('acepta_condiciones')->default(false);

            // Huellas HMAC (App\Support\IdentityHash) para cruzar afiliados con
            // los asociados del Portal de Pagos sin comparar datos en claro.
            $table->string('document_hash', 64)->nullable()->index();
            $table->string('email_hash', 64)->nullable()->index();

            // Primer envío (cuándo llegó la persona) y último; `envios` cuenta
            // cuántas veces llenó el formulario.
            $table->timestamp('enviado_at')->nullable()->index();
            $table->timestamp('ultimo_envio_at')->nullable();
            $table->unsignedInteger('envios')->default(1);
            $table->string('source_url', 1000)->nullable();
            $table->json('payload')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('afiliaciones');
    }
};
