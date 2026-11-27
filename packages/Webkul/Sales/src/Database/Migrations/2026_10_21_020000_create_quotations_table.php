<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('quotations', function (Blueprint $table) {
            $table->increments('id');
            $table->string('quotation_number')->unique();
            $table->string('status')->default('pending'); // draft, pending, accepted, rejected, expired, converted

            // Customer Info (registered or manual)
            $table->integer('customer_id')->unsigned()->nullable();
            $table->boolean('is_manual_customer')->default(false);
            $table->string('customer_name');
            $table->string('customer_email')->nullable();
            $table->string('customer_phone')->nullable();
            $table->string('customer_company')->nullable();
            $table->text('customer_address')->nullable();

            // Admin creator and Channel
            $table->integer('user_id')->unsigned()->nullable(); // admin id
            $table->integer('channel_id')->unsigned()->nullable();

            // Currency & Quantities
            $table->string('currency_code')->default('USD');
            $table->decimal('currency_rate', 12, 4)->default(1.0000);
            $table->integer('total_qty')->default(0);

            // Financial Totals
            $table->decimal('sub_total', 12, 4)->default(0);
            $table->decimal('base_sub_total', 12, 4)->default(0);
            $table->decimal('discount_percent', 12, 4)->default(0)->nullable();
            $table->decimal('discount_amount', 12, 4)->default(0)->nullable();
            $table->decimal('base_discount_amount', 12, 4)->default(0)->nullable();
            $table->decimal('shipping_amount', 12, 4)->default(0)->nullable();
            $table->decimal('base_shipping_amount', 12, 4)->default(0)->nullable();
            $table->decimal('tax_amount', 12, 4)->default(0)->nullable();
            $table->decimal('base_tax_amount', 12, 4)->default(0)->nullable();
            $table->decimal('grand_total', 12, 4)->default(0);
            $table->decimal('base_grand_total', 12, 4)->default(0);

            // Validity and Terms
            $table->date('valid_until')->nullable();
            $table->text('payment_terms')->nullable();
            $table->text('delivery_terms')->nullable();
            $table->text('notes')->nullable();

            // Conversion tracking
            $table->integer('order_id')->unsigned()->nullable();

            $table->timestamps();

            // Foreign Keys
            $table->foreign('customer_id')->references('id')->on('customers')->onDelete('set null');
            $table->foreign('channel_id')->references('id')->on('channels')->onDelete('set null');
            $table->foreign('user_id')->references('id')->on('admins')->onDelete('set null');
            $table->foreign('order_id')->references('id')->on('orders')->onDelete('set null');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('quotations');
    }
};
