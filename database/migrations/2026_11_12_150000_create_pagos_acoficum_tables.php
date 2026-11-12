<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pagos_ventas', function (Blueprint $table) {
            $table->string('id', 36)->primary();
            $table->string('reference')->nullable();
            $table->string('status')->index();
            $table->decimal('amount', 14, 2)->default(0);
            $table->string('currency', 3)->nullable();
            $table->string('payment_method')->nullable();
            $table->string('card_brand')->nullable();
            $table->string('failure_reason')->nullable();
            $table->unsignedSmallInteger('retry_count')->default(0);
            $table->timestamp('paid_at')->nullable()->index();
            $table->timestamp('refunded_at')->nullable();
            $table->timestamp('api_created_at')->nullable();
            $table->timestamp('api_updated_at')->nullable()->index();

            $table->string('product_id', 36)->nullable()->index();
            $table->string('product_name')->nullable();
            $table->string('product_type')->nullable();
            $table->string('plan_id', 36)->nullable();
            $table->string('plan_name')->nullable();
            $table->decimal('plan_price', 14, 2)->nullable();
            $table->string('plan_interval')->nullable();
            $table->unsignedSmallInteger('plan_interval_count')->nullable();
            $table->string('subscription_id', 36)->nullable();
            $table->string('subscription_status')->nullable();
            $table->unsignedInteger('users_quantity')->nullable();
            $table->decimal('discount_amount', 14, 2)->nullable();
            $table->string('coupon_code')->nullable();

            $table->string('customer_id', 36)->nullable()->index();
            $table->string('company_id', 36)->nullable();
            $table->string('person_type')->nullable();
            $table->string('country')->nullable();
            $table->string('city')->nullable();
            $table->string('economic_sector')->nullable();

            $table->string('invoice_number')->nullable();
            $table->string('invoice_status')->nullable();
            $table->string('dian_status')->nullable();
            $table->decimal('invoice_subtotal', 14, 2)->nullable();
            $table->decimal('invoice_tax', 14, 2)->nullable();
            $table->decimal('invoice_discount', 14, 2)->nullable();
            $table->decimal('invoice_total', 14, 2)->nullable();
            $table->date('invoice_issue_date')->nullable();

            $table->timestamp('synced_at')->index();
        });

        Schema::create('pagos_productos', function (Blueprint $table) {
            $table->string('id', 36)->primary();
            $table->string('name');
            $table->string('slug')->nullable();
            $table->string('type')->nullable();
            $table->boolean('active')->default(true);
            $table->string('website')->nullable();
            $table->timestamp('api_created_at')->nullable();
            $table->timestamp('api_updated_at')->nullable();
            $table->timestamp('deleted_at')->nullable();
            $table->timestamp('synced_at')->index();
        });

        Schema::create('pagos_clientes', function (Blueprint $table) {
            $table->string('id', 36)->primary();
            $table->string('company_id', 36)->nullable()->index();
            $table->string('status')->nullable();
            $table->string('document_type')->nullable();
            $table->boolean('email_verified')->default(false);
            $table->string('person_type')->nullable();
            $table->string('country')->nullable();
            $table->string('city')->nullable();
            $table->string('economic_sector')->nullable();
            $table->boolean('paying_from_abroad')->default(false);
            $table->boolean('requires_electronic_invoice')->default(false);
            $table->timestamp('subscribed_at')->nullable();
            $table->timestamp('api_created_at')->nullable();
            $table->timestamp('api_updated_at')->nullable();
            $table->timestamp('synced_at')->index();
        });

        Schema::create('pagos_sync_states', function (Blueprint $table) {
            $table->string('resource')->primary();
            $table->timestamp('cursor_at')->nullable();
            $table->timestamp('last_full_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pagos_sync_states');
        Schema::dropIfExists('pagos_clientes');
        Schema::dropIfExists('pagos_productos');
        Schema::dropIfExists('pagos_ventas');
    }
};
