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
        Schema::create('quotation_items', function (Blueprint $table) {
            $table->increments('id');
            $table->integer('quotation_id')->unsigned();
            $table->integer('product_id')->unsigned()->nullable();

            $table->string('sku')->nullable();
            $table->string('name');
            $table->text('description')->nullable();
            $table->text('image_url')->nullable();

            $table->integer('qty')->default(1);

            // Standard product catalog price
            $table->decimal('price', 12, 4)->default(0);
            $table->decimal('base_price', 12, 4)->default(0);

            // Custom negotiated / offer unit price
            $table->decimal('custom_price', 12, 4)->default(0);
            $table->decimal('base_custom_price', 12, 4)->default(0);

            // Item total
            $table->decimal('total', 12, 4)->default(0);
            $table->decimal('base_total', 12, 4)->default(0);

            // Selected product variants and options JSON
            $table->json('additional')->nullable();

            $table->timestamps();

            // Foreign Keys
            $table->foreign('quotation_id')->references('id')->on('quotations')->onDelete('cascade');
            $table->foreign('product_id')->references('id')->on('products')->onDelete('set null');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('quotation_items');
    }
};
