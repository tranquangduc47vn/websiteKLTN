<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Lịch sử xuất Report Center. Chỉ metadata, không lưu nội dung file.
 * Không chạy trên DB live khi chưa được phê duyệt migrate.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('report_export_histories')) {
            return;
        }

        Schema::create('report_export_histories', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('admin_id');
            $table->string('admin_name', 120)->nullable();
            $table->string('report_key', 64);
            $table->string('report_title', 120);
            $table->string('format', 16);
            $table->json('filters_snapshot')->nullable();
            $table->string('status', 16);
            $table->unsignedInteger('row_count')->nullable();
            $table->string('filename', 180)->nullable();
            $table->string('error_summary', 200)->nullable();
            $table->dateTime('created_at')->useCurrent();

            $table->index(['created_at', 'id'], 'idx_report_export_histories_time');
            $table->index(['admin_id', 'created_at'], 'idx_report_export_histories_admin');
            $table->index(['report_key', 'format', 'created_at'], 'idx_report_export_histories_report');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('report_export_histories');
    }
};
