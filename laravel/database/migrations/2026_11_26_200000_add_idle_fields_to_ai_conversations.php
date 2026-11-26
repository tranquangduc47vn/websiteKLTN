<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Idle timeout chat — KHÔNG chạy trên live webshop trước khi operator xác nhận.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('ai_conversations')) {
            return;
        }

        Schema::table('ai_conversations', function (Blueprint $table): void {
            if (! Schema::hasColumn('ai_conversations', 'last_activity_at')) {
                $table->dateTime('last_activity_at')->nullable()->after('last_message_at');
            }
            if (! Schema::hasColumn('ai_conversations', 'idle_prompt_at')) {
                $table->dateTime('idle_prompt_at')->nullable()->after('last_activity_at');
            }
            if (! Schema::hasColumn('ai_conversations', 'closed_at')) {
                $table->dateTime('closed_at')->nullable()->after('idle_prompt_at');
            }
            if (! Schema::hasColumn('ai_conversations', 'close_reason')) {
                $table->string('close_reason', 40)->nullable()->after('closed_at');
            }
        });

        if (Schema::hasColumn('ai_conversations', 'last_activity_at')) {
            DB::table('ai_conversations')
                ->whereNull('last_activity_at')
                ->update(['last_activity_at' => DB::raw('COALESCE(last_message_at, started_at, NOW())')]);
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('ai_conversations')) {
            return;
        }

        Schema::table('ai_conversations', function (Blueprint $table): void {
            foreach (['close_reason', 'closed_at', 'idle_prompt_at', 'last_activity_at'] as $col) {
                if (Schema::hasColumn('ai_conversations', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};