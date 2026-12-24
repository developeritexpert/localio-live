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
     * Add performance indexes for Admin Meta Tags cursor pagination, filtering, and lookups.
     * Backward-compatible and non-destructive.
     */
    public function up(): void
    {
        if (Schema::hasTable('categories')) {
            Schema::table('categories', function (Blueprint $table) {
                if (!$this->hasIndex('categories', 'idx_categories_parent_id')) {
                    $table->index(['parent_id', 'id'], 'idx_categories_parent_id');
                }
            });
        }

        if (Schema::hasTable('category_translations')) {
            Schema::table('category_translations', function (Blueprint $table) {
                if (!$this->hasIndex('category_translations', 'idx_ct_cat_lang')) {
                    $table->index(['category_id', 'lang_id'], 'idx_ct_cat_lang');
                }
                if (!$this->hasIndex('category_translations', 'idx_ct_lang_name')) {
                    $table->index(['lang_id', 'name'], 'idx_ct_lang_name');
                }
            });
        }

        if (Schema::hasTable('business_translations')) {
            Schema::table('business_translations', function (Blueprint $table) {
                if (!$this->hasIndex('business_translations', 'idx_bt_lang_name')) {
                    $table->index(['lang_id', 'name'], 'idx_bt_lang_name');
                }
            });
        }

        if (Schema::hasTable('category_feature_contents')) {
            Schema::table('category_feature_contents', function (Blueprint $table) {
                if (!$this->hasIndex('category_feature_contents', 'idx_cfc_cat_feat_lang')) {
                    $table->index(['category_id', 'feature_id', 'lang_id'], 'idx_cfc_cat_feat_lang');
                }
            });
        }

        if (Schema::hasTable('meta_tag_rules')) {
            Schema::table('meta_tag_rules', function (Blueprint $table) {
                if (!$this->hasIndex('meta_tag_rules', 'idx_mtr_entity_lang')) {
                    $table->index(['entity_type', 'lang_id'], 'idx_mtr_entity_lang');
                }
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('categories') && $this->hasIndex('categories', 'idx_categories_parent_id')) {
            Schema::table('categories', fn (Blueprint $table) => $table->dropIndex('idx_categories_parent_id'));
        }

        if (Schema::hasTable('category_translations')) {
            Schema::table('category_translations', function (Blueprint $table) {
                if ($this->hasIndex('category_translations', 'idx_ct_cat_lang')) {
                    $table->dropIndex('idx_ct_cat_lang');
                }
                if ($this->hasIndex('category_translations', 'idx_ct_lang_name')) {
                    $table->dropIndex('idx_ct_lang_name');
                }
            });
        }

        if (Schema::hasTable('business_translations') && $this->hasIndex('business_translations', 'idx_bt_lang_name')) {
            Schema::table('business_translations', fn (Blueprint $table) => $table->dropIndex('idx_bt_lang_name'));
        }

        if (Schema::hasTable('category_feature_contents') && $this->hasIndex('category_feature_contents', 'idx_cfc_cat_feat_lang')) {
            Schema::table('category_feature_contents', fn (Blueprint $table) => $table->dropIndex('idx_cfc_cat_feat_lang'));
        }

        if (Schema::hasTable('meta_tag_rules') && $this->hasIndex('meta_tag_rules', 'idx_mtr_entity_lang')) {
            Schema::table('meta_tag_rules', fn (Blueprint $table) => $table->dropIndex('idx_mtr_entity_lang'));
        }
    }
};
