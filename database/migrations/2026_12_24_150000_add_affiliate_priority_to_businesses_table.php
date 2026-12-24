<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected function hasIndex(string $table, string $indexName): bool
    {
        $connection = Schema::getConnection();
        $driver = $connection->getDriverName();

        if ($driver === 'sqlite') {
            $indexes = DB::select("PRAGMA index_list('{$table}')");
            foreach ($indexes as $index) {
                if (($index->name ?? null) === $indexName) {
                    return true;
                }
            }

            return false;
        }

        $dbName = $connection->getDatabaseName();
        $result = DB::select(
            'SELECT COUNT(1) AS cnt FROM information_schema.statistics WHERE table_schema = ? AND table_name = ? AND index_name = ?',
            [$dbName, $table, $indexName]
        );

        return !empty($result[0]->cnt);
    }

    /**
     * Add affiliate_priority (1 = most important, 10 = least important) to businesses.
     * Existing rows receive default 10 without modifying any existing data.
     */
    public function up(): void
    {
        if (!Schema::hasTable('businesses')) {
            return;
        }

        if (!Schema::hasColumn('businesses', 'affiliate_priority')) {
            Schema::table('businesses', function (Blueprint $table) {
                $table->unsignedTinyInteger('affiliate_priority')
                    ->default(10)
                    ->after('is_affiliate');
            });
        }

        if (!$this->hasIndex('businesses', 'idx_businesses_affiliate_rank')) {
            Schema::table('businesses', function (Blueprint $table) {
                $table->index(
                    ['is_affiliate', 'status', 'category_id', 'affiliate_priority'],
                    'idx_businesses_affiliate_rank'
                );
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (!Schema::hasTable('businesses')) {
            return;
        }

        if ($this->hasIndex('businesses', 'idx_businesses_affiliate_rank')) {
            Schema::table('businesses', function (Blueprint $table) {
                $table->dropIndex('idx_businesses_affiliate_rank');
            });
        }

        if (Schema::hasColumn('businesses', 'affiliate_priority')) {
            Schema::table('businesses', function (Blueprint $table) {
                $table->dropColumn('affiliate_priority');
            });
        }
    }
};
