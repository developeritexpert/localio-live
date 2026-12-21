<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('business_imports', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->index();
            $table->char('active_key', 64)->nullable()->unique();
            $table->string('status', 16)->default('queued')->index();
            $table->unsignedBigInteger('category_id')->nullable();
            $table->boolean('update_existing');
            $table->unsignedInteger('total');
            foreach (['processed', 'created', 'updated', 'skipped', 'attempts'] as $counter) {
                $table->unsignedInteger($counter)->default(0);
            }
            $table->text('skip_examples')->nullable();
            $table->timestamps();
        });
        Schema::create('business_import_chunks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('import_id')->constrained('business_imports')->cascadeOnDelete();
            $table->longText('payload');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('business_import_chunks');
        Schema::dropIfExists('business_imports');
    }
};
