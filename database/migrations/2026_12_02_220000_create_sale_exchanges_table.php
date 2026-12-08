<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('sale_exchanges')) {
            Schema::create('sale_exchanges', function (Blueprint $table) {
                $table->id();
                $table->string('exchange_no', 50)->unique();
                $table->date('exchange_date');
                $table->unsignedBigInteger('original_sale_id');
                $table->unsignedBigInteger('sale_return_id')->nullable();
                $table->unsignedBigInteger('replacement_sale_id')->nullable();
                $table->unsignedBigInteger('customer_id')->nullable();
                $table->unsignedBigInteger('warehouse_id');
                $table->decimal('return_total', 15, 2)->default(0);
                $table->decimal('replacement_total', 15, 2)->default(0);
                $table->decimal('difference_amount', 15, 2)->default(0);
                $table->string('settlement_type', 50)->default('even_exchange');
                $table->unsignedBigInteger('payment_account_id')->nullable();
                $table->decimal('paid_amount', 15, 2)->default(0);
                $table->decimal('refund_amount', 15, 2)->default(0);
                $table->decimal('credit_amount', 15, 2)->default(0);
                $table->text('remarks')->nullable();
                $table->unsignedBigInteger('created_by')->nullable();
                $table->timestamps();

                $table->index('original_sale_id');
                $table->index('customer_id');
                $table->index('exchange_date');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('sale_exchanges');
    }
};
