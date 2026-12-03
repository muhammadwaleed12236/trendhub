<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('sale_exchanges')) {
            Schema::table('sale_exchanges', function (Blueprint $table) {
                $table->unsignedBigInteger('original_sale_id')->nullable()->change();
                if (!Schema::hasColumn('sale_exchanges', 'exchange_type')) {
                    $table->string('exchange_type', 20)->default('direct')->after('exchange_date');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('sale_exchanges')) {
            Schema::table('sale_exchanges', function (Blueprint $table) {
                if (Schema::hasColumn('sale_exchanges', 'exchange_type')) {
                    $table->dropColumn('exchange_type');
                }
            });
        }
    }
};
