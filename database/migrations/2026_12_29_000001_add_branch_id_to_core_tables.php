<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tables that should be scoped by branch_id.
     */
    protected array $tables = [
        'users',
        'warehouses',
        'sales',
        'purchases',
        'sale_returns',
        'purchase_returns',
        'sale_exchanges',
        'customers',
        'vendors',
        'customer_ledgers',
        'vendor_ledgers',
        'customer_payments',
        'vendor_payments',
        'stock_movements',
        'stock_adjustments',
        'stock_transfers',
    ];

    public function up(): void
    {
        // Ensure a default branch exists so all existing records remain intact.
        if (Schema::hasTable('branches') && DB::table('branches')->count() === 0) {
            $firstUserId = Schema::hasTable('users')
                ? (DB::table('users')->orderBy('id')->value('id') ?? 1)
                : 1;

            DB::table('branches')->insert([
                'name' => 'Main Branch',
                'address' => 'Head Office',
                'number' => '0000-0000000',
                'user_id' => $firstUserId,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $defaultBranchId = Schema::hasTable('branches')
            ? (DB::table('branches')->orderBy('id')->value('id') ?? 1)
            : 1;

        foreach ($this->tables as $tableName) {
            if (!Schema::hasTable($tableName)) {
                continue;
            }

            if (!Schema::hasColumn($tableName, 'branch_id')) {
                Schema::table($tableName, function (Blueprint $table) {
                    $table->unsignedBigInteger('branch_id')->nullable()->index();
                });

                DB::table($tableName)
                    ->whereNull('branch_id')
                    ->update(['branch_id' => $defaultBranchId]);
            }
        }
    }

    public function down(): void
    {
        foreach ($this->tables as $tableName) {
            if (Schema::hasTable($tableName) && Schema::hasColumn($tableName, 'branch_id')) {
                Schema::table($tableName, function (Blueprint $table) {
                    $table->dropIndex([$table->getTable() . '_branch_id_index']);
                    $table->dropColumn('branch_id');
                });
            }
        }
    }
};
