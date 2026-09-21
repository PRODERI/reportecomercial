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
        Schema::create('data_snapshots', function (Blueprint $table) {
            $table->id();
            $table->string('source'); // 'crm_acoficum' | 'bitrix24' (legado) | 'ga4' | 'facebook_ads'
            $table->timestamp('extracted_at');
            $table->string('status'); // 'ok' | 'error' | 'partial'
            $table->text('error_message')->nullable();
            $table->json('payload');
            $table->timestamps();

            $table->index(['source', 'extracted_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('data_snapshots');
    }
};
