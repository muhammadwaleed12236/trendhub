<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected array $tables = [
        'accounts',
        'account_histories',
        'expense_vouchers',
        'payment_vouchers',
        'receipts_vouchers',
        'vouchers',
        'voucher_masters',
        'journal_entries',
    ];

    public function up(): void
    {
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
