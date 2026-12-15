<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ai_batch_jobs', function (Blueprint $table) {
            if (!Schema::hasColumn('ai_batch_jobs', 'exported_at')) {
                $table->timestamp('exported_at')->nullable()->after('completed_at')->index();
            }
            if (!Schema::hasColumn('ai_batch_jobs', 'export_requested_at')) {
                $table->timestamp('export_requested_at')->nullable()->after('exported_at');
            }
            if (!Schema::hasColumn('ai_batch_jobs', 'last_export_token')) {
                $table->string('last_export_token', 64)->nullable()->after('export_requested_at')->index();
            }
            if (!Schema::hasColumn('ai_batch_jobs', 'export_count')) {
                $table->unsignedInteger('export_count')->default(0)->after('last_export_token');
            }
        });
    }

    public function down(): void
    {
        Schema::table('ai_batch_jobs', function (Blueprint $table) {
            if (Schema::hasColumn('ai_batch_jobs', 'exported_at')) {
                $table->dropIndex(['exported_at']);
            }
            if (Schema::hasColumn('ai_batch_jobs', 'last_export_token')) {
                $table->dropIndex(['last_export_token']);
            }

            $cols = [];
            foreach (['exported_at', 'export_requested_at', 'last_export_token', 'export_count'] as $col) {
                if (Schema::hasColumn('ai_batch_jobs', $col)) {
                    $cols[] = $col;
                }
            }
            if (!empty($cols)) {
                $table->dropColumn($cols);
            }
        });
    }
};
