<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Add optional internal-only admin business URL column.
     */
    public function up(): void
    {
        if (!Schema::hasColumn('businesses', 'admin_business_url')) {
            Schema::table('businesses', function (Blueprint $table) {
                $table->string('admin_business_url', 500)
                    ->nullable()
                    ->after('screenshot_display_category');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasColumn('businesses', 'admin_business_url')) {
            Schema::table('businesses', function (Blueprint $table) {
                $table->dropColumn('admin_business_url');
            });
        }
    }
};
