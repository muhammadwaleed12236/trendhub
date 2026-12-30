<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('warehouse_stocks') && !Schema::hasColumn('warehouse_stocks', 'branch_id')) {
            Schema::table('warehouse_stocks', function (Blueprint $table) {
                $table->unsignedBigInteger('branch_id')->nullable()->index()->after('warehouse_id');
            });

            $defaultBranchId = Schema::hasTable('branches')
                ? (DB::table('branches')->orderBy('id')->value('id') ?? 1)
                : 1;

            DB::table('warehouse_stocks')
                ->whereNull('branch_id')
                ->update(['branch_id' => $defaultBranchId]);
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('warehouse_stocks') && Schema::hasColumn('warehouse_stocks', 'branch_id')) {
            Schema::table('warehouse_stocks', function (Blueprint $table) {
                $table->dropIndex(['branch_id']);
                $table->dropColumn('branch_id');
            });
        }
    }
};
