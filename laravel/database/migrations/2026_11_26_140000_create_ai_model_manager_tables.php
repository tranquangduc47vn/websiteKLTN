<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * AI Model Manager — chưa chạy trên DB live `webshop` (xem docs/reports/AI_MODEL_MANAGER_IMPLEMENTATION.md).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('ai_models')) {
            Schema::create('ai_models', function (Blueprint $table) {
                $table->id();
                $table->string('name', 120);
                $table->string('provider', 32);
                $table->string('model_id', 128);
                $table->text('api_key_encrypted');
                $table->boolean('is_active')->default(true);
                $table->boolean('is_default')->default(false);
                $table->string('last_test_status', 32)->nullable();
                $table->dateTime('last_tested_at')->nullable();
                $table->text('notes')->nullable();
                $table->dateTime('created_at')->nullable();
                $table->dateTime('updated_at')->nullable();
                $table->index(['provider', 'is_active']);
            });
        }

        if (! Schema::hasTable('ai_feature_bindings')) {
            Schema::create('ai_feature_bindings', function (Blueprint $table) {
                $table->string('feature', 64)->primary();
                $table->unsignedBigInteger('ai_model_id')->nullable();
                $table->dateTime('updated_at')->nullable();
                $table->foreign('ai_model_id')->references('id')->on('ai_models')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_feature_bindings');
        Schema::dropIfExists('ai_models');
    }
};