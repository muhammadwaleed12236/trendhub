<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['sale_returns', 'sale_exchanges'] as $tableName) {
            if (!Schema::hasTable($tableName)) {
                continue;
            }

            Schema::table($tableName, function (Blueprint $table) use ($tableName) {
                if (!Schema::hasColumn($tableName, 'uuid')) {
                    $table->string('uuid', 64)->nullable()->unique()->after('id');
                }
                if (!Schema::hasColumn($tableName, 'is_synced')) {
                    $table->boolean('is_synced')->default(0)->index()->after('uuid');
                }
            });

            // Backfill existing pre-sync records with UUIDs & mark synced so old historical records do not re-push
            $existingRows = DB::table($tableName)->whereNull('uuid')->select('id')->get();
            foreach ($existingRows as $row) {
                DB::table($tableName)
                    ->where('id', $row->id)
                    ->update([
                        'uuid' => (string) Str::uuid(),
                        'is_synced' => 1,
                    ]);
            }
        }
    }

    public function down(): void
    {
        foreach (['sale_returns', 'sale_exchanges'] as $tableName) {
            if (!Schema::hasTable($tableName)) {
                continue;
            }

            Schema::table($tableName, function (Blueprint $table) use ($tableName) {
                if (Schema::hasColumn($tableName, 'is_synced')) {
                    $table->dropColumn('is_synced');
                }
                if (Schema::hasColumn($tableName, 'uuid')) {
                    $table->dropUnique([$tableName . '_uuid_unique']);
                    $table->dropColumn('uuid');
                }
            });
        }
    }
};
