<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('business_faq_feedbacks', function (Blueprint $table) {
            $table->unsignedBigInteger('business_faq_id')->nullable()->change();
            // Null for issue reports and historical votes without a known translation.
            $table->string('answer_key', 120)->nullable();
            $table->unique(['user_id', 'answer_key'], 'faq_user_answer');
            $table->index(['answer_key', 'is_helpful'], 'faq_answer_totals');
            $table->index(['user_id', 'business_faq_id'], 'faq_legacy_user');
        });
    }

    public function down(): void
    {
        if (DB::table('business_faq_feedbacks')->whereNotNull('answer_key')->exists()) {
            throw new RuntimeException('Keep the additive schema to preserve FAQ ratings.');
        }
        Schema::table('business_faq_feedbacks', function (Blueprint $table) {
            $table->dropUnique('faq_user_answer');
            $table->dropIndex('faq_answer_totals');
            $table->dropIndex('faq_legacy_user');
            $table->dropColumn('answer_key');
            $table->unsignedBigInteger('business_faq_id')->nullable(false)->change();
        });
    }
};
