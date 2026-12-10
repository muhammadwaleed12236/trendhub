<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inward_gatepass_items', function (Blueprint $table) {
            if (!Schema::hasColumn('inward_gatepass_items', 'color')) {
                $table->text('color')->nullable()->after('product_id');
            }
        });
    }

    public function down(): void
    {
        Schema::table('inward_gatepass_items', function (Blueprint $table) {
            if (Schema::hasColumn('inward_gatepass_items', 'color')) {
                $table->dropColumn('color');
            }
        });
    }
};
