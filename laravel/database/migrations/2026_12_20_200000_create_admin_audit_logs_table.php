<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Nhật ký thao tác quản trị (append-only).
 * Không FK tới admins để giữ lịch sử khi tài khoản bị xóa.
 * Không backfill hoạt động quá khứ. Chưa chạy trên DB live khi chưa được phê duyệt migrate.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('admin_audit_logs')) {
            return;
        }

        Schema::create('admin_audit_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->string('actor_type', 16);
            $table->string('actor_role', 16)->nullable();
            $table->string('actor_name', 120)->nullable();
            $table->string('action', 64);
            $table->string('target_type', 64)->nullable();
            $table->unsignedBigInteger('target_id')->nullable();
            $table->string('description', 255);
            $table->json('before_json')->nullable();
            $table->json('after_json')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->string('event_key', 120)->nullable();
            $table->dateTime('created_at')->useCurrent();

            $table->unique('event_key', 'uq_admin_audit_logs_event_key');
            $table->index(['created_at', 'id'], 'idx_admin_audit_logs_time');
            $table->index(['actor_id', 'created_at'], 'idx_admin_audit_logs_actor');
            $table->index(['action', 'created_at'], 'idx_admin_audit_logs_action');
            $table->index(['target_type', 'target_id'], 'idx_admin_audit_logs_target');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('admin_audit_logs');
    }
};
